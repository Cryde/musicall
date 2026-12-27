<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Enum\BandSpace\MembershipStatus;
use App\Repository\Message\ChatPollRepository;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Voting on a poll of the chat (#1644). */
#[ResetDatabase]
class ChatPollVoteTest extends ChatPollTestCase
{
    use ClockSensitiveTrait;

    public function test_a_single_answer_moves_the_vote(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: [0 => [$chanteuse, $batteur]]);
        [$first, $second] = $poll->optionIds();
        $hub = self::getContainer()->get(RecordingHub::class);

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$second]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)]],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'not_answered' => [],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
        $this->assertSame(['Nuit blanche' => ['chanteuse'], 'Le phare' => ['batteur']], $this->votesInDatabase($poll));

        // One private signal to the whole band, a tag and never the votes.
        $this->assertCount(1, $hub->updates);
        $this->assertTrue($hub->updates[0]->isPrivate());
        $this->assertEqualsCanonicalizing(
            ['/users/' . $chanteuse->user->id . '/notifications', '/users/' . $batteur->user->id . '/notifications'],
            $hub->updates[0]->getTopics(),
        );
        $this->assertSame(json_encode([
            'type' => 'band_space_message_changed',
            'band_space_id' => (string) $space->id,
            'thread_id' => (string) $channel->id,
            'message_id' => (string) $poll->message->id,
            'change' => 'poll',
        ]), $hub->updates[0]->getData());
    }

    public function test_the_same_answer_again_changes_nothing(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['allowsMultiple' => true], votes: [0 => [$batteur], 1 => [$batteur]]);
        [$first, $second] = $poll->optionIds();
        $hub = self::getContainer()->get(RecordingHub::class);

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$second, $first]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => true,
            'allows_member_options' => false,
            'hides_results' => false,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)]],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)]],
            ],
            'answered' => [$this->expectedMember($batteur)],
            'not_answered' => [$this->expectedMember($chanteuse)],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
        $this->assertSame(['Nuit blanche' => ['batteur'], 'Le phare' => ['batteur']], $this->votesInDatabase($poll));
        $this->assertSame([], $hub->updates);
    }

    /** Everybody but the viewer has answered: still nothing before the last answer, for the member voting too. */
    public function test_a_vote_that_is_not_the_last_shows_no_result(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $this->member($space, 'bassiste', 3);
        $poll = $this->poll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse]]);
        [$first, $second] = $poll->optionIds();

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$second]);

        $this->assertResponseIsSuccessful();
        $body = $this->responseBody();
        $this->assertResultsAreLeftOut($body['poll']);
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => true,
            'are_results_hidden' => true,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => null, 'voters' => null],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'not_answered' => [['id' => $body['poll']['not_answered'][0]['id'], 'display_name' => 'bassiste', 'profile_picture_url' => null]],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
        $this->assertNull(self::getContainer()->get(ChatPollRepository::class)->find($poll->id)?->resultsShownDatetime);
    }

    /** Former members do not count: nobody waits for them. */
    public function test_the_last_answer_shows_the_results(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $this->member($space, 'ancien', 3, MembershipStatus::Left);
        $poll = $this->poll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse]]);
        [$first, $second] = $poll->optionIds();
        self::mockTime('2026-09-12 09:00:00');

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$second]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => true,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)]],
            ],
            'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
            'not_answered' => [],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
        $this->assertEquals(
            new \DateTimeImmutable('2026-09-12 09:00:00'),
            self::getContainer()->get(ChatPollRepository::class)->find($poll->id)?->resultsShownDatetime,
        );
    }

    /** An empty list takes the answer back, and what everybody has read is not hidden again. */
    public function test_results_once_shown_survive_a_withdrawn_answer_and_a_new_member(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $nouveau = $this->member($space, 'nouveau', 20);
        $poll = $this->poll(
            $channel,
            $chanteuse,
            ['hidesResults' => true, 'resultsShownDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00')],
            votes: [0 => [$chanteuse], 1 => [$batteur]],
        );
        [$first, $second] = $poll->optionIds();

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, []);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals(['@context' => '/api/contexts/ChatMessage'] + $this->expectedMessage($poll->message, $space, [
            'kind' => 'question',
            'question' => 'On enregistre quoi en premier ?',
            'allows_multiple' => false,
            'allows_member_options' => false,
            'hides_results' => true,
            'are_results_hidden' => false,
            'options' => [
                ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($chanteuse)]],
                ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
            ],
            'answered' => [$this->expectedMember($chanteuse)],
            'not_answered' => [$this->expectedMember($batteur), $this->expectedMember($nouveau)],
            'closed_datetime' => null,
            'can_close' => false,
        ]));
        $this->assertSame(['Nuit blanche' => ['chanteuse'], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    /**
     * @return iterable<string, array{mixed, string, string, string}>
     */
    public static function invalidAnswers(): iterable
    {
        yield 'two answers on a single answer poll' => [['first', 'second'], 'option_ids', 'Ce sondage n\'accepte qu\'une seule réponse', '756b1212-697c-468d-a9ad-50dd783bb169'];
        yield 'an answer of another poll' => [['other'], 'option_ids[0]', 'Cette réponse ne fait pas partie du sondage', '8e179f1b-97aa-4560-a02f-2a8b42e49df7'];
        yield 'an unknown answer' => [['0192f3a4-5b6c-7d8e-9f01-23456789abcd'], 'option_ids[0]', 'Cette réponse ne fait pas partie du sondage', '8e179f1b-97aa-4560-a02f-2a8b42e49df7'];
        yield 'not an id' => [[['first']], 'option_ids[0]', 'Cette réponse ne fait pas partie du sondage', '8e179f1b-97aa-4560-a02f-2a8b42e49df7'];
        yield 'a null id' => [[null], 'option_ids[0]', 'Cette réponse ne fait pas partie du sondage', 'ad32d13f-c3d4-423b-909a-857b961eb720'];
        yield 'ids under keys' => [['a' => 'first'], 'option_ids', 'Cette réponse ne fait pas partie du sondage', 'ba785a8c-82cb-4283-967c-3cf342181b40'];
        // Not a withdrawal: that takes an empty list, said out loud.
        yield 'no list at all' => [null, 'option_ids', 'Indique les réponses choisies', 'ad32d13f-c3d4-423b-909a-857b961eb720'];
    }

    #[DataProvider('invalidAnswers')]
    public function test_an_invalid_answer_is_refused(mixed $answer, string $propertyPath, string $message, string $code): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, votes: [0 => [$batteur]]);
        $other = $this->poll($channel, $chanteuse);
        $ids = ['first' => $poll->optionIds()[0], 'second' => $poll->optionIds()[1], 'other' => $other->optionIds()[0]];
        $resolved = is_array($answer) ? array_map(static fn (mixed $id): mixed => is_string($id) ? $ids[$id] ?? $id : $id, $answer) : null;

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('PUT', $this->url($space, $poll->message, '/poll/votes'), $resolved === null ? [] : ['option_ids' => $resolved], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals($this->expectedViolation($propertyPath, $message, $code));
        $this->assertSame(['Nuit blanche' => ['batteur'], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_a_closed_poll_takes_no_vote(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00')], votes: [0 => [$batteur]]);

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$poll->optionIds()[1]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Ce sondage est clôturé'));
        $this->assertSame(['Nuit blanche' => ['batteur'], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_a_message_without_a_poll_takes_no_vote(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $message = MessageFactory::new(['thread' => $channel, 'author' => $chanteuse->user, 'content' => 'salut'])->create();

        $this->client->loginUser($batteur->user);
        $this->client->jsonRequest('PUT', $this->url($space, $message, '/poll/votes'), ['option_ids' => []], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals($this->expectedError(404, 'Sondage introuvable'));
    }

    public function test_a_poll_of_another_band_is_not_found(): void
    {
        [$space, , , $batteur] = $this->band();
        $otherSpace = BandSpaceFactory::new()->create();
        $elsewhere = $this->poll(MessageThreadFactory::new()->forBandSpace($otherSpace)->create(), $this->member($otherSpace, 'voisin', 1));

        $this->client->loginUser($batteur->user);
        $this->vote($space, $elsewhere, [$elsewhere->optionIds()[0]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals($this->expectedError(404, 'Message introuvable'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($elsewhere));
    }

    public function test_a_non_member_cannot_vote(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse);
        $voisin = $this->member(BandSpaceFactory::new()->create(), 'voisin', 1);

        $this->client->loginUser($voisin->user);
        $this->vote($space, $poll, [$poll->optionIds()[0]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Tu n\'es pas membre de ce Band Space'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_nobody_votes_in_a_space_pending_deletion(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+20 days')]);
        $poll = $this->poll($channel, $chanteuse);

        $this->client->loginUser($batteur->user);
        $this->vote($space, $poll, [$poll->optionIds()[0]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals($this->expectedError(409, 'Cet espace est en attente de suppression, les modifications sont désactivées'));
        $this->assertSame(['Nuit blanche' => [], 'Le phare' => []], $this->votesInDatabase($poll));
    }

    public function test_an_anonymous_visitor_cannot_vote(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse);

        $this->vote($space, $poll, [$poll->optionIds()[0]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }
}
