<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\Message;
use App\Enum\BandSpace\Role;
use App\Enum\Notification\PushCategory;
use App\Messenger\SendPushNotification;
use App\Repository\Message\MessageRepository;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Envelope;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Closing a poll of the chat, and the message that gives its result (#1645). */
#[ResetDatabase]
class ChatPollCloseTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    public function test_the_creator_closes_a_poll_and_its_result_is_sent(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band(['name' => 'Les Cactus']);
        $bassiste = $this->member($space, 'bassiste', 3);
        $poll = $this->poll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse, $batteur], 1 => [$batteur]]);
        [$first, $second] = $poll->optionIds();
        $hub = self::getContainer()->get(RecordingHub::class);
        self::mockTime('2026-09-12 09:00:00');

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll);

        // The poll's own message, its hidden results now shown.
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => true,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 2, 'voters' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)]],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)]],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'not_answered' => [$this->expectedMember($bassiste)],
            'closed_datetime' => '2026-09-12T09:00:00+00:00',
            'can_close' => false,
        ]));

        $result = $this->onlyResult();
        $this->assertSame('Résultat : Nuit blanche, 2 voix sur 3', $result->content);
        $this->assertSame((string) $chanteuse->user->id, (string) $result->author->id);
        $this->assertSame((string) $poll->message->id, (string) $result->replyTo?->id);
        $this->assertSame((string) $result->id, (string) $result->thread->lastMessage?->id);
        $this->assertSame((string) $chanteuse->user->id, (string) $poll->closedBy?->id);
        $this->assertEqualsCanonicalizing([(string) $chanteuse->id, (string) $batteur->id, (string) $bassiste->id], $poll->askedMembershipIds);

        // The new message first, then the poll that folds: two private signals, and no vote in either.
        $signals = array_map(static fn ($update): array => json_decode($update->getData(), true, flags: JSON_THROW_ON_ERROR), $hub->updates);
        $this->assertSame([
            ['type' => 'band_space_message', 'band_space_id' => (string) $space->id, 'thread_id' => (string) $channel->id, 'message_id' => (string) $result->id],
            ['type' => 'band_space_message_changed', 'band_space_id' => (string) $space->id, 'thread_id' => (string) $channel->id, 'message_id' => (string) $poll->message->id, 'change' => 'poll'],
        ], $signals);

        $push = static fn (string $userId): SendPushNotification => new SendPushNotification(
            $userId,
            'Les Cactus',
            'chanteuse : Résultat : Nuit blanche, 2 voix sur 3',
            ['type' => 'band_space_message', 'route' => '/band/' . $space->id . '/chat?message=' . $result->id],
            PushCategory::BandChat,
            'band_chat_' . $space->id,
        );
        $this->assertEquals([$push((string) $batteur->user->id), $push((string) $bassiste->user->id)], $this->queuedPushes());
    }

    public function test_an_admin_closes_the_poll_of_another_member(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $batteur->role = Role::Admin;
        $poll = $this->poll($channel, $chanteuse, votes: [1 => [$chanteuse]]);
        [$first, $second] = $poll->optionIds();
        self::mockTime('2026-09-12 09:00:00');

        $this->client->loginUser($batteur->user);
        $this->close($space, $poll);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            // Sending the result is reading the chat.
            'read_by_usernames' => ['batteur'],
            'read_by_display_names' => ['batteur'],
            'read_count' => 1,
        ] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]],
            ],
            'answered' => [$this->expectedMember($chanteuse)],
            'not_answered' => [$this->expectedMember($batteur)],
            'closed_datetime' => '2026-09-12T09:00:00+00:00',
            'can_close' => false,
        ]));
        $result = $this->onlyResult();
        $this->assertSame('Résultat : Le phare, 1 voix sur 2', $result->content);
        $this->assertSame((string) $batteur->user->id, (string) $result->author->id);
    }

    /** @return iterable<string, array{string, array<int, int>, string}> locale, votes per option, the sentence */
    public static function results(): iterable
    {
        yield 'one winner' => ['fr', [0 => 2], 'Résultat : Nuit blanche, 2 voix sur 2'];
        yield 'one winner in English' => ['en', [0 => 2], 'Result: Nuit blanche, 2 votes out of 2'];
        yield 'one vote in English' => ['en', [0 => 1], 'Result: Nuit blanche, 1 vote out of 2'];
        yield 'a tie' => ['fr', [0 => 1, 1 => 1], 'Résultat : égalité à 1 voix sur 2 (Nuit blanche, Le phare)'];
        yield 'a tie in English' => ['en', [0 => 1, 1 => 1], 'Result: a tie at 1 vote out of 2 (Nuit blanche, Le phare)'];
        yield 'no vote' => ['fr', [], 'Résultat : aucune réponse'];
        yield 'no vote in English' => ['en', [], 'Result: no answer'];
    }

    /**
     * In the language of the member who closes, the page's ahead of the account's (French here).
     *
     * @param array<int, int> $voteCounts
     */
    #[DataProvider('results')]
    public function test_the_message_says_the_result_in_words(string $locale, array $voteCounts, string $expected): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: self::votesOf([$chanteuse, $batteur], $voteCounts));

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll, ['HTTP_X_LOCALE' => $locale]);

        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, $this->onlyResult()->content);
    }

    /** The answer is quoted, not addressed: nobody gets a mention push, so nobody may miss the chat one. */
    public function test_an_answer_that_reads_as_a_mention_still_pushes_everybody(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, labels: ['@[tous]', 'Personne'], votes: [0 => [$batteur]]);

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll);

        $this->assertResponseIsSuccessful();
        $pushes = $this->queuedPushes();
        $this->assertCount(1, $pushes);
        $this->assertInstanceOf(SendPushNotification::class, $pushes[0]);
        $this->assertSame((string) $batteur->user->id, $pushes[0]->userId);
        $this->assertSame('chanteuse : Résultat : @tous, 1 voix sur 2', $pushes[0]->body);
    }

    /**
     * One transaction, whose first read is the poll's lock: a vote is then in the count or refused. Two
     * connections would show it, and the tests have one.
     */
    public function test_the_poll_is_locked_until_its_result_is_written(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: [0 => [$chanteuse]]);

        $this->client->enableProfiler();
        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll);

        $this->assertResponseIsSuccessful();
        $profile = $this->client->getProfile();
        $this->assertNotFalse($profile);
        $queries = array_column($profile->getCollector('db')->getQueries()['default'], 'sql');
        $lock = array_find_key($queries, static fn (string $sql): bool => preg_match('/FROM chat_poll\b.*FOR UPDATE$/', $sql) === 1);
        $this->assertNotNull($lock);
        // The members, the thread, then the poll, and no plain read before: it would fix the snapshot too early.
        $this->assertStringContainsString('FROM fos_user', $queries[$lock - 2]);
        $this->assertStringEndsWith('FOR UPDATE', $queries[$lock - 2]);
        $this->assertSame('SELECT 1 FROM message_thread t0 WHERE t0.id = ? FOR UPDATE', $queries[$lock - 1]);
        $this->assertSame('"START TRANSACTION"', $queries[$lock - 3]);
        $untilCommit = implode("\n", array_slice($queries, $lock, (int) array_search('"COMMIT"', array_slice($queries, $lock), true)));
        $this->assertStringContainsString("\nUPDATE chat_poll SET closed_datetime", $untilCommit);
        $this->assertStringContainsString("\nINSERT INTO message (", $untilCommit);
    }

    /** What the second of two members closing at once gets: the lock made it wait for the first. */
    public function test_a_closed_poll_is_not_closed_again(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00')]);

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Ce sondage est clôturé'));
        $this->assertNothingWasSent();
        $this->assertEquals(new \DateTimeImmutable('2026-09-11 08:00:00'), $poll->closedDatetime);
    }

    public function test_another_member_cannot_close_a_poll(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: [0 => [$batteur]]);

        $this->client->loginUser($batteur->user);
        $this->close($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Seul l\'auteur du sondage ou un administrateur peut le clôturer'));
        $this->assertNothingWasSent();
        $this->assertNull($poll->closedDatetime);
    }

    public function test_a_message_without_a_poll_is_not_closed(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $message = MessageFactory::new(['thread' => $channel, 'author' => $chanteuse->user, 'content' => 'salut'])->create();

        $this->client->loginUser($chanteuse->user);
        $this->client->request('POST', $this->url($space, $message, '/poll/close'), [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals($this->expectedError(404, 'Sondage introuvable'));
        $this->assertNothingWasSent();
    }

    public function test_a_poll_of_another_band_is_not_found(): void
    {
        [$space, , $chanteuse] = $this->band();
        $chanteuse->role = Role::Admin;
        $otherSpace = BandSpaceFactory::new()->create();
        $elsewhere = $this->poll(MessageThreadFactory::new()->forBandSpace($otherSpace)->create(), $this->member($otherSpace, 'voisin', 1));

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $elsewhere);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals($this->expectedError(404, 'Message introuvable'));
        $this->assertNothingWasSent();
        $this->assertNull($elsewhere->closedDatetime);
    }

    public function test_a_non_member_cannot_close_a_poll(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse);
        $voisin = $this->member(BandSpaceFactory::new()->create(), 'voisin', 1);

        $this->client->loginUser($voisin->user);
        $this->close($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Tu n\'es pas membre de ce Band Space'));
        $this->assertNothingWasSent();
        $this->assertNull($poll->closedDatetime);
    }

    public function test_nobody_closes_a_poll_in_a_space_pending_deletion(): void
    {
        [$space, $channel, $chanteuse] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+20 days')]);
        $poll = $this->poll($channel, $chanteuse);

        $this->client->loginUser($chanteuse->user);
        $this->close($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Cet espace est en attente de suppression, les modifications sont désactivées'));
        $this->assertNothingWasSent();
        $this->assertNull($poll->closedDatetime);
    }

    public function test_an_anonymous_visitor_cannot_close_a_poll(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse);

        $this->close($space, $poll);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    /** @param array<string, string> $server */
    private function close(BandSpace $space, ChatPoll $poll, array $server = []): void
    {
        $this->client->request('POST', $this->url($space, $poll->message, '/poll/close'), [], [], $server + self::HEADERS);
    }

    private function onlyResult(): Message
    {
        $results = self::getContainer()->get(MessageRepository::class)->findBy(['isPollResult' => true]);
        $this->assertCount(1, $results);

        return $results[0];
    }

    private function assertNothingWasSent(): void
    {
        $this->assertSame(0, self::getContainer()->get(MessageRepository::class)->count(['isPollResult' => true]));
        $this->assertSame([], self::getContainer()->get(RecordingHub::class)->updates);
        $this->assertSame([], $this->queuedPushes());
    }

    /** @return list<object> */
    private function queuedPushes(): array
    {
        return array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), self::getQueuedMessages('async'));
    }
}
