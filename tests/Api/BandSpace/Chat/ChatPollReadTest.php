<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Entity\Message\ChatPollVote;
use App\Enum\BandSpace\MembershipStatus;
use App\Repository\Message\ChatPollRepository;
use App\Repository\Message\MessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** What a poll of the chat (#1644) reads as, and what editing or deleting its message does. */
#[ResetDatabase]
class ChatPollReadTest extends ChatPollTestCase
{
    /** An open one, one whose results are hidden and a closed one a former member voted on, on the same page. */
    public function test_the_list_loads_its_polls_in_one_query(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $ancien = $this->member($space, 'ancien', 3, MembershipStatus::Left);
        $bassiste = $this->member($space, 'bassiste', 4);
        $open = $this->poll($channel, $chanteuse, ['allowsMultiple' => true], votes: [0 => [$bassiste, $batteur], 1 => [$batteur]], creationDatetime: '2026-09-10 20:00:00');
        $hidden = $this->poll($channel, $chanteuse, ['hidesResults' => true], ['Oui', 'Non'], [1 => [$bassiste, $batteur]], 'On garde le batteur ?', '2026-09-10 20:01:00');
        $closed = $this->poll(
            $channel,
            $batteur,
            ['closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00'), 'closedBy' => $batteur->user],
            ['Noir', 'Blanc'],
            [0 => [$ancien, $chanteuse]],
            'Quelle couleur ?',
            '2026-09-10 20:02:00',
        );

        $this->client->loginUser($batteur->user);
        $this->client->enableProfiler();
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 3,
            'member' => [
                // The viewer's own, and still not editable. The votes of the member who left stay.
                $this->expectedMessage($closed->message, $space, [
                    'kind' => 'question',
                    'question' => 'Quelle couleur ?',
                    'allows_multiple' => false,
                    'allows_member_options' => false,
                    'hides_results' => false,
                    'are_results_hidden' => false,
                    'options' => [
                        [
                            'id' => $closed->optionIds()[0],
                            'label' => 'Noir',
                            'added_by' => null,
                            'is_my_vote' => false,
                            'vote_count' => 2,
                            'voters' => [$this->expectedMember($chanteuse), $this->expectedMember($ancien)],
                        ],
                        ['id' => $closed->optionIds()[1], 'label' => 'Blanc', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                    ],
                    'answered' => [$this->expectedMember($chanteuse), $this->expectedMember($ancien)],
                    'not_answered' => [$this->expectedMember($batteur), $this->expectedMember($bassiste)],
                    'closed_datetime' => '2026-09-11T08:00:00+00:00',
                    'can_close' => false,
                ]),
                // No count and no voter: who answered, and the viewer's own vote.
                $this->expectedMessage($hidden->message, $space, [
                    'kind' => 'question',
                    'question' => 'On garde le batteur ?',
                    'allows_multiple' => false,
                    'allows_member_options' => false,
                    'hides_results' => true,
                    'are_results_hidden' => true,
                    'options' => [
                        ['id' => $hidden->optionIds()[0], 'label' => 'Oui', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
                        ['id' => $hidden->optionIds()[1], 'label' => 'Non', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => null, 'voters' => null],
                    ],
                    'answered' => [$this->expectedMember($batteur), $this->expectedMember($bassiste)],
                    'not_answered' => [$this->expectedMember($chanteuse)],
                    'closed_datetime' => null,
                    'can_close' => false,
                ]),
                $this->expectedMessage($open->message, $space, [
                    'kind' => 'question',
                    'question' => 'On enregistre quoi en premier ?',
                    'allows_multiple' => true,
                    'allows_member_options' => false,
                    'hides_results' => false,
                    'are_results_hidden' => false,
                    'options' => [
                        [
                            'id' => $open->optionIds()[0],
                            'label' => 'Nuit blanche',
                            'added_by' => null,
                            'is_my_vote' => true,
                            'vote_count' => 2,
                            'voters' => [$this->expectedMember($batteur), $this->expectedMember($bassiste)],
                        ],
                        [
                            'id' => $open->optionIds()[1],
                            'label' => 'Le phare',
                            'added_by' => null,
                            'is_my_vote' => true,
                            'vote_count' => 1,
                            'voters' => [$this->expectedMember($batteur)],
                        ],
                    ],
                    'answered' => [$this->expectedMember($batteur), $this->expectedMember($bassiste)],
                    'not_answered' => [$this->expectedMember($chanteuse)],
                    'closed_datetime' => null,
                    'can_close' => false,
                ]),
            ],
        ]);
        $this->assertResultsAreLeftOut($this->responseBody()['member'][1]['poll']);
        $this->assertCount(1, $this->queriesReading('chat_poll'));
        $this->assertNoQueryReadsTable('chat_poll_option');
        $this->assertNoQueryReadsTable('chat_poll_vote');
    }

    /** The creator reads no more than anybody else, and the window is no back door. */
    public function test_the_window_hides_the_results_from_the_creator_too(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll($channel, $chanteuse, ['hidesResults' => true], ['Oui', 'Non'], [1 => [$batteur]], 'On garde le batteur ?');

        $this->client->loginUser($chanteuse->user);
        $this->client->request(
            'GET',
            '/api/band_spaces/' . $space->id . '/chat/message_window?around=' . $poll->message->id,
            [],
            [],
            ['HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessageWindow',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/message_window',
            '@type' => 'ChatMessageWindow',
            'band_space_id' => (string) $space->id,
            'messages' => [
                $this->expectedMessage($poll->message, $space, [
                    'kind' => 'question',
                    'question' => 'On garde le batteur ?',
                    'allows_multiple' => false,
                    'allows_member_options' => false,
                    'hides_results' => true,
                    'are_results_hidden' => true,
                    'options' => [
                        ['id' => $poll->optionIds()[0], 'label' => 'Oui', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
                        ['id' => $poll->optionIds()[1], 'label' => 'Non', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => null, 'voters' => null],
                    ],
                    'answered' => [$this->expectedMember($batteur)],
                    'not_answered' => [$this->expectedMember($chanteuse)],
                    'closed_datetime' => null,
                    'can_close' => true,
                ]),
            ],
            'has_older' => false,
            'has_newer' => false,
            'total_items' => 1,
        ]);
        $this->assertResultsAreLeftOut($this->responseBody()['messages'][0]['poll']);
    }

    /** Closing it is refused there, so no button offers it (#1645). */
    public function test_a_poll_cannot_be_closed_in_a_space_pending_deletion(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band(['deletionScheduledDatetime' => new \DateTimeImmutable('+20 days')]);
        $poll = $this->poll($channel, $chanteuse, [], ['Oui', 'Non'], [], 'On garde le batteur ?');

        $this->client->loginUser($chanteuse->user);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                $this->expectedMessage($poll->message, $space, [
                    'kind' => 'question',
                    'question' => 'On garde le batteur ?',
                    'allows_multiple' => false,
                    'allows_member_options' => false,
                    'hides_results' => false,
                    'are_results_hidden' => false,
                    'options' => [
                        ['id' => $poll->optionIds()[0], 'label' => 'Oui', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                        ['id' => $poll->optionIds()[1], 'label' => 'Non', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                    ],
                    'answered' => [],
                    'not_answered' => [$this->expectedMember($chanteuse), $this->expectedMember($batteur)],
                    'closed_datetime' => null,
                    'can_close' => false,
                ]),
            ],
        ]);
    }

    public function test_closing_a_poll_shows_its_hidden_results(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $poll = $this->poll(
            $channel,
            $chanteuse,
            ['hidesResults' => true, 'closedDatetime' => new \DateTimeImmutable('2026-09-11 08:00:00')],
            ['Oui', 'Non'],
            [1 => [$batteur]],
        );

        $this->client->loginUser($batteur->user);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                $this->expectedMessage($poll->message, $space, [
                    'kind' => 'question',
                    'question' => 'On enregistre quoi en premier ?',
                    'allows_multiple' => false,
                    'allows_member_options' => false,
                    'hides_results' => true,
                    'are_results_hidden' => false,
                    'options' => [
                        ['id' => $poll->optionIds()[0], 'label' => 'Oui', 'added_by' => null, 'is_my_vote' => false, 'vote_count' => 0, 'voters' => []],
                        ['id' => $poll->optionIds()[1], 'label' => 'Non', 'added_by' => null, 'is_my_vote' => true, 'vote_count' => 1, 'voters' => [$this->expectedMember($batteur)]],
                    ],
                    'answered' => [$this->expectedMember($batteur)],
                    'not_answered' => [$this->expectedMember($chanteuse)],
                    'closed_datetime' => '2026-09-11T08:00:00+00:00',
                    'can_close' => false,
                ]),
            ],
        ]);
    }

    public function test_a_poll_cannot_be_edited(): void
    {
        [$space, $channel, $chanteuse] = $this->band();
        $poll = $this->poll($channel, $chanteuse);

        $this->client->loginUser($chanteuse->user);
        $this->client->jsonRequest(
            'PATCH',
            $this->url($space, $poll->message),
            ['content' => 'On enregistre quoi en dernier ?'],
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals($this->expectedError(403, 'Un sondage ne peut pas être modifié'));
        $this->assertSame('On enregistre quoi en premier ?', self::getContainer()->get(MessageRepository::class)->find($poll->message->id)?->content);
    }

    public function test_deleting_the_message_deletes_its_poll_and_no_other(): void
    {
        [$space, $channel, $chanteuse, $batteur] = $this->band();
        $deleted = $this->poll($channel, $chanteuse, votes: [0 => [$chanteuse, $batteur]]);
        $kept = $this->poll($channel, $chanteuse, votes: [1 => [$batteur]]);
        $keptId = (string) $kept->id;

        $this->client->loginUser($chanteuse->user);
        $this->client->request('DELETE', $this->url($space, $deleted->message));

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $polls = self::getContainer()->get(ChatPollRepository::class)->findAll();
        $this->assertSame([$keptId], array_map(static fn (ChatPoll $poll): string => (string) $poll->id, $polls));
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->assertSame(2, $entityManager->getRepository(ChatPollOption::class)->count());
        $this->assertSame(1, $entityManager->getRepository(ChatPollVote::class)->count());
    }
}
