<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Enum\BandSpace\MembershipStatus;
use App\Repository\BandSpace\Filter\TaskFilter;
use App\Repository\BandSpace\TaskRepository;
use App\Repository\Message\ChatPollRepository;
use App\Repository\Message\MessageRepository;
use App\Tests\Factory\Message\MessageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** What the message giving the result of a poll (#1645) reads as, and what can still be done with it. */
#[ResetDatabase]
class ChatPollResultTest extends ChatPollTestCase
{
    /**
     * On one page: the result, an ordinary reply to the same poll, and the poll. The members are those of the
     * day it was closed: one who joined or came back since is not awaited, one who left since still is.
     */
    public function test_a_result_ranks_the_answers_and_a_plain_reply_has_none(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $bassiste = $this->member($space, 'bassiste', 3);
        $parti = $this->member($space, 'parti', 4, MembershipStatus::Left);
        $this->member($space, 'revenu', 5);
        $poll = $this->closedPoll($channel, $chanteuse, [1 => [$batteur, $chanteuse], 2 => [$bassiste]], asked: [$chanteuse, $batteur, $bassiste, $parti]);
        $reply = $this->answerTo($poll, $batteur, 'enfin', '2026-09-11 08:01:00');
        $result = $this->resultMessage($poll, $chanteuse);
        [$first, $second, $third] = $poll->optionIds();

        $this->client->loginUser($chanteuse->user);
        $this->client->enableProfiler();
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $quote = $this->expectedQuote($poll);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 3,
            'member' => [
                // The viewer's own, and still not editable.
                ['reply_to' => $quote] + $this->expectedMessage($result, $space, null, [
                    'message_id' => (string) $poll->message->id,
                    'question' => 'On enregistre quoi en premier ?',
                    'options' => [
                        ['id' => $second, 'label' => 'Le phare', 'vote_count' => 2, 'voters' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)], 'is_winner' => true],
                        ['id' => $third, 'label' => 'Rouge vif', 'vote_count' => 1, 'voters' => [$this->expectedMember($bassiste)], 'is_winner' => false],
                        ['id' => $first, 'label' => 'Nuit blanche', 'vote_count' => 0, 'voters' => [], 'is_winner' => false],
                    ],
                    'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur), $this->expectedMember($bassiste)],
                    'not_answered' => [$this->expectedMember($parti)],
                ]),
                ['reply_to' => $quote] + $this->expectedMessage($reply, $space, null),
                $this->expectedMessage($poll->message, $space, [
                    'kind' => 'question',
                    'question' => 'On enregistre quoi en premier ?',
                    'allows_multiple' => false,
                    'allows_member_options' => false,
                    'hides_results' => false,
                    'are_results_hidden' => false,
                    'options' => [
                        ['id' => $first, 'label' => 'Nuit blanche', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                        ['id' => $second, 'label' => 'Le phare', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 2, 'voters' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)]],
                        ['id' => $third, 'label' => 'Rouge vif', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 1, 'voters' => [$this->expectedMember($bassiste)]],
                    ],
                    'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur), $this->expectedMember($bassiste)],
                    'not_answered' => [$this->expectedMember($parti)],
                    'closed_datetime' => '2026-09-11T08:00:00+00:00',
                    'can_close' => false,
                ]),
            ],
        ]);
        $this->assertCount(1, $this->queriesReading('chat_poll'));
    }

    /** @return iterable<string, array{array<int, int>, array<string, bool>}> votes per option, who wins in the order shown */
    public static function outcomes(): iterable
    {
        yield 'a tie marks every answer at the top' => [[0 => 1, 2 => 1], ['Nuit blanche' => true, 'Rouge vif' => true, 'Le phare' => false]];
        yield 'no vote, no winner' => [[], ['Nuit blanche' => false, 'Le phare' => false, 'Rouge vif' => false]];
    }

    /**
     * @param array<int, int>     $voteCounts
     * @param array<string, bool> $expected
     */
    #[DataProvider('outcomes')]
    public function test_who_wins(array $voteCounts, array $expected): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->closedPoll($channel, $chanteuse, self::votesOf([$chanteuse, $batteur], $voteCounts));
        $result = $this->resultMessage($poll, $chanteuse);

        $this->client->loginUser($batteur->user);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/message_window?around=' . $result->id, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $message = array_find($this->responseBody()['messages'], static fn (array $message): bool => $message['id'] === (string) $result->id);
        $this->assertNotNull($message);
        $this->assertSame($expected, array_column($message['poll_result']['options'], 'is_winner', 'label'));
    }

    public function test_a_result_cannot_be_edited(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $result = $this->resultMessage($this->closedPoll($channel, $chanteuse), $chanteuse);

        $this->client->loginUser($chanteuse->user);
        $this->edit($space, $result);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Le résultat d\'un sondage ne peut pas être modifié'));
        $this->assertSame('Résultat : Le phare, 2 voix sur 4', self::getContainer()->get(MessageRepository::class)->find($result->id)?->content);
    }

    public function test_a_result_cannot_be_edited_once_its_poll_is_deleted(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->closedPoll($channel, $chanteuse);
        $result = $this->resultMessage($poll, $chanteuse);
        $this->withoutItsPoll($poll);

        $this->client->loginUser($chanteuse->user);
        $this->edit($space, $result);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Le résultat d\'un sondage ne peut pas être modifié'));
    }

    public function test_deleting_a_closed_poll_leaves_its_result(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->closedPoll($channel, $chanteuse, [1 => [$batteur]]);
        $result = $this->resultMessage($poll, $batteur);

        $this->client->loginUser($chanteuse->user);
        $this->client->request('DELETE', $this->url($space, $poll->message));

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(0, self::getContainer()->get(ChatPollRepository::class)->count());
        $messages = self::getContainer()->get(MessageRepository::class);
        $this->assertTrue($messages->find($poll->message->id)?->isDeleted());
        $this->assertSame('', $messages->find($poll->message->id)->content);
        $kept = $messages->find($result->id);
        $this->assertFalse($kept?->isDeleted());
        $this->assertSame('Résultat : Le phare, 2 voix sur 4', $kept->content);
        $this->assertTrue($kept->isPollResult);
    }

    /** Only the text is left, still in nobody's edit box. */
    public function test_the_result_of_a_deleted_poll_is_its_text(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->closedPoll($channel, $chanteuse);
        $result = $this->resultMessage($poll, $chanteuse);
        $this->withoutItsPoll($poll);

        $this->client->loginUser($chanteuse->user);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                ['reply_to' => $this->expectedQuote($poll)] + $this->expectedMessage($result, $space, null),
                ['editable_content' => 'On enregistre quoi en premier ?'] + $this->expectedMessage($poll->message, $space, null),
            ],
        ]);
    }

    public function test_a_deleted_result_is_a_tombstone_like_any_other(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->closedPoll($channel, $chanteuse);
        $result = $this->resultMessage($poll, $chanteuse);

        $this->client->loginUser($chanteuse->user);
        $this->client->request('DELETE', $this->url($space, $result));

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $deleted = self::getContainer()->get(MessageRepository::class)->find($result->id);
        $this->assertTrue($deleted?->isDeleted());
        $this->assertSame('', $deleted->content);
        $this->assertFalse($deleted->isPollResult);
        $this->assertSame(1, self::getContainer()->get(ChatPollRepository::class)->count());
    }

    /** @return iterable<string, array{array<int, int>, bool, string, string}> votes per option, whether the poll is still there, title, description */
    public static function tasks(): iterable
    {
        $question = "Message de chanteuse dans la discussion du groupe :\n\nOn enregistre quoi en premier ?";

        yield 'the answer that won' => [[0 => 2, 1 => 1], true, 'Nuit blanche', $question];
        // Nothing was settled, so the task is to settle it, between the answers level at the top.
        yield 'a tie' => [[0 => 1, 2 => 1], true, 'On enregistre quoi en premier ?', $question . "\n\nÀ égalité : Nuit blanche, Rouge vif"];
        yield 'no vote' => [[], true, 'On enregistre quoi en premier ?', $question];
        yield 'the poll is gone' => [[0 => 2], false, 'Résultat : Le phare, 2 voix sur 4', "Message de batteur dans la discussion du groupe :\n\nRésultat : Le phare, 2 voix sur 4"];
    }

    /** @param array<int, int> $voteCounts */
    #[DataProvider('tasks')]
    public function test_a_result_becomes_a_task(array $voteCounts, bool $hasPoll, string $title, string $description): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->closedPoll($channel, $chanteuse, self::votesOf([$chanteuse, $batteur], $voteCounts));
        $result = $this->resultMessage($poll, $batteur);
        if (!$hasPoll) {
            $this->withoutItsPoll($poll);
        }

        // Neither the creator nor an admin nor whoever closed it: any member takes a result further.
        $bassiste = $this->member($space, 'bassiste', 3);
        $this->client->loginUser($bassiste->user);
        $this->client->request('POST', $this->url($space, $result, '/task'), [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $tasks = self::getContainer()->get(TaskRepository::class)->findByBandSpace($space, new TaskFilter());
        $this->assertCount(1, $tasks);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Task',
            '@id' => '/api/band_spaces/' . $space->id . '/tasks/' . $tasks[0]->id,
            '@type' => 'Task',
            'id' => (string) $tasks[0]->id,
            'band_space_id' => (string) $space->id,
            'title' => $title,
            'description' => $description,
            'text_version' => 1,
            'status' => 'todo',
            'priority' => 'normal',
            'due_date' => null,
            'created_by_id' => (string) $bassiste->user->id,
            'created_by_username' => 'bassiste',
            'created_by_display_name' => 'bassiste',
            'category_id' => null,
            'category_name' => null,
            'assignees' => [],
            'archive_datetime' => null,
            'completed_datetime' => null,
            'position' => 0,
            'creation_datetime' => $tasks[0]->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => null,
            'comment_count' => 0,
            'file_count' => 0,
            'linked_message_id' => (string) $result->id,
        ]);
    }

    /**
     * @param array<int, list<BandSpaceMembership>> $votes
     * @param list<BandSpaceMembership>             $asked
     */
    private function closedPoll(MessageThread $channel, BandSpaceMembership $creator, array $votes = [], array $asked = []): ChatPoll
    {
        return $this->poll(
            $channel,
            $creator,
            [
                'closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00'),
                'closedBy' => $creator->user,
                'askedMembershipIds' => array_map(static fn (BandSpaceMembership $membership): string => (string) $membership->id, $asked),
            ],
            ['Nuit blanche', 'Le phare', 'Rouge vif'],
            $votes,
        );
    }

    private function resultMessage(ChatPoll $poll, BandSpaceMembership $closer): Message
    {
        return $this->answerTo($poll, $closer, 'Résultat : Le phare, 2 voix sur 4', '2026-09-11 08:02:00', isPollResult: true);
    }

    private function answerTo(ChatPoll $poll, BandSpaceMembership $author, string $content, string $creationDatetime, bool $isPollResult = false): Message
    {
        return MessageFactory::new([
            'thread' => $poll->message->thread,
            'author' => $author->user,
            'content' => $content,
            'creationDatetime' => new \DateTimeImmutable($creationDatetime),
            'replyTo' => $poll->message,
            'isPollResult' => $isPollResult,
        ])->create();
    }

    private function withoutItsPoll(ChatPoll $poll): void
    {
        self::getContainer()->get(ChatPollRepository::class)->deleteByMessage($poll->message);
    }

    private function edit(BandSpace $space, Message $message): void
    {
        $this->client->jsonRequest(
            'PATCH',
            $this->url($space, $message),
            ['content' => 'Résultat : Nuit blanche, 4 voix sur 4'],
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );
    }

    /** @return array<string, mixed> */
    private function expectedQuote(ChatPoll $poll): array
    {
        return [
            'id' => (string) $poll->message->id,
            'author_id' => (string) $poll->message->author->id,
            'author_display_name' => $poll->message->author->username,
            'excerpt' => $poll->message->content,
            'has_image' => false,
            'has_voice_note' => false,
            'is_deleted' => false,
        ];
    }
}
