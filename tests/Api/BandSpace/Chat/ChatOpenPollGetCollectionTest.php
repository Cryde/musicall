<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\ChatPoll;
use App\Enum\BandSpace\MembershipStatus;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\Message\MessageMentionFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** The bar of the chat's open polls (#1647). */
#[ResetDatabase]
class ChatOpenPollGetCollectionTest extends ChatPollTestCase
{
    public function test_not_logged(): void
    {
        [$space] = $this->band();

        $this->getOpenPolls($space);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    public function test_a_non_member_cannot_read_them(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $this->poll($channel, $chanteuse);
        $stranger = UserFactory::new()->asBaseUser()->create(['username' => 'inconnu', 'email' => 'inconnu@test.com']);

        $this->client->loginUser($stranger);
        $this->getOpenPolls($space);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Tu n\'es pas membre de ce Band Space'));
    }

    public function test_a_former_member_cannot_read_them(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $this->poll($channel, $chanteuse);
        $ancien = $this->member($space, 'ancien', 3, MembershipStatus::Left);

        $this->client->loginUser($ancien->user);
        $this->getOpenPolls($space);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Tu n\'es pas membre de ce Band Space'));
    }

    /** Two choices of one member are one answer, and the results a poll hides are not in here at all. */
    public function test_the_polls_waiting_for_the_reader_come_first_then_the_newest(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $bassiste = $this->member($space, 'bassiste', 3);
        $this->member($space, 'ancien', 4, MembershipStatus::Left);

        $answered = $this->poll($channel, $batteur, ['allowsMultiple' => true], votes: [0 => [$batteur, $chanteuse], 1 => [$batteur]], question: 'Quelle chanson ?', creationDatetime: '2026-09-10 20:04:00');
        $waitingOld = $this->poll($channel, $chanteuse, question: 'Quelle salle ?', creationDatetime: '2026-09-10 20:01:00');
        $answeredOld = $this->poll($channel, $chanteuse, votes: [1 => [$batteur]], question: 'Quel jour ?', creationDatetime: '2026-09-10 20:02:00');
        $waitingNew = $this->poll($channel, $chanteuse, ['hidesResults' => true], votes: [0 => [$chanteuse, $bassiste]], question: 'Quelle couleur ?', creationDatetime: '2026-09-10 20:03:00');

        $this->client->loginUser($batteur->user);
        $this->getOpenPolls($space);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedCollection($space, [
            $this->expectedOpenPoll($waitingNew, 'Quelle couleur ?', 'chanteuse', 2, 3, false),
            $this->expectedOpenPoll($waitingOld, 'Quelle salle ?', 'chanteuse', 0, 3, false),
            $this->expectedOpenPoll($answered, 'Quelle chanson ?', 'batteur', 2, 3, true),
            $this->expectedOpenPoll($answeredOld, 'Quel jour ?', 'chanteuse', 1, 3, true),
        ]));
    }

    public function test_a_closed_poll_and_the_polls_of_another_band_are_left_out(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $this->poll($channel, $chanteuse, ['closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00'), 'closedBy' => $chanteuse->user]);
        $otherSpace = BandSpaceFactory::new()->create();
        $this->poll(MessageThreadFactory::new()->forBandSpace($otherSpace)->create(), $this->member($otherSpace, 'guitariste', 1));
        $open = $this->poll($channel, $chanteuse, question: 'Quelle salle ?');

        $this->client->loginUser($batteur->user);
        $this->getOpenPolls($space);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedCollection($space, [
            $this->expectedOpenPoll($open, 'Quelle salle ?', 'chanteuse', 0, 2, false),
        ]));
    }

    public function test_a_chat_with_no_open_poll_is_empty(): void
    {
        [$space, , $chanteuse] = $this->band();

        $this->client->loginUser($chanteuse->user);
        $this->getOpenPolls($space);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedCollection($space, []));
    }

    /** As the poll's card reads: a mention as a name, a closed account under its label. */
    public function test_the_question_is_plain_text_and_a_closed_account_is_not_named(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, question: sprintf("@[%s] garde\nquoi & pourquoi ?", $batteur->user->id));
        MessageMentionFactory::new(['message' => $poll->message, 'mentionedUser' => $batteur->user])->create();
        $chanteuse->user->username = 'deleted_3f2504e0';
        $chanteuse->user->deletionDatetime = new \DateTimeImmutable('2026-09-12 10:00:00');
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->client->loginUser($batteur->user);
        $this->getOpenPolls($space);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedCollection($space, [
            $this->expectedOpenPoll($poll, '@batteur garde quoi & pourquoi ?', 'Utilisateur supprimé', 0, 2, false),
        ]));
    }

    public function test_a_space_pending_deletion_still_lists_them(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+30 days')]);
        $poll = $this->poll($channel, $chanteuse, question: 'Quelle salle ?');

        $this->client->loginUser($batteur->user);
        $this->getOpenPolls($space);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedCollection($space, [
            $this->expectedOpenPoll($poll, 'Quelle salle ?', 'chanteuse', 0, 2, false),
        ]));
    }

    public function test_the_number_of_polls_does_not_change_the_number_of_queries(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $expected = [];
        foreach (range(9, 1) as $minute) {
            $poll = $this->poll($channel, $chanteuse, votes: [0 => [$chanteuse, $batteur]], question: 'Question ' . $minute, creationDatetime: sprintf('2026-09-10 20:%02d:00', $minute));
            $expected[] = $this->expectedOpenPoll($poll, 'Question ' . $minute, 'chanteuse', 2, 2, true);
        }

        $this->client->loginUser($batteur->user);
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine')->getManager()->clear();
        $this->getOpenPolls($space);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedCollection($space, $expected));
        $this->assertCount(2, $this->queriesReading('chat_poll'), 'One for the polls, one for who answered them');
        $this->assertCount(0, $this->queriesReading('message'));
        $this->assertCount(0, $this->queriesReading('chat_poll_vote'));
    }

    private function getOpenPolls(BandSpace $space): void
    {
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/open_polls', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);
    }

    /**
     * @param list<array<string, mixed>> $openPolls
     *
     * @return array<string, mixed>
     */
    private function expectedCollection(BandSpace $space, array $openPolls): array
    {
        return [
            '@context' => '/api/contexts/ChatOpenPoll',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/open_polls',
            '@type' => 'Collection',
            'totalItems' => count($openPolls),
            'member' => $openPolls,
        ];
    }

    /** @return array<string, mixed> */
    private function expectedOpenPoll(ChatPoll $poll, string $question, string $author, int $answeredCount, int $memberCount, bool $hasAnswered): array
    {
        return [
            '@id' => '/api/chat_open_polls/' . $poll->message->id,
            '@type' => 'ChatOpenPoll',
            'message_id' => (string) $poll->message->id,
            'question' => $question,
            'kind' => 'question',
            'author_display_name' => $author,
            'answered_count' => $answeredCount,
            'member_count' => $memberCount,
            'has_answered' => $hasAnswered,
        ];
    }
}
