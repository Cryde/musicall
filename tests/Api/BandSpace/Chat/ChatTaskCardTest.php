<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Chat;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\Task;
use App\Entity\Message\Message;
use App\Entity\Message\MessageThread;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceSearchResultType;
use App\Enum\BandSpace\TaskStatus;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TaskFactory;
use App\Tests\Factory\Message\MessageAttachmentFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A task card in the chat shows its status, its due date and who it is assigned to (#1550).
 */
#[ResetDatabase]
class ChatTaskCardTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_a_task_carries_its_status_due_date_and_assignees(): void
    {
        [$space, $member] = $this->band();
        $lea = $this->bandMate($space, 'lea', 'Léa');
        $bassist = $this->bandMate($space, 'bassiste');
        $task = TaskFactory::new()->create([
            'bandSpace' => $space,
            'createdBy' => $member,
            'title' => "Réparer l'ampli",
            'status' => TaskStatus::InProgress,
            'dueDate' => new DateTimeImmutable('2026-12-23'),
            'assignees' => new ArrayCollection([$lea, $bassist]),
        ]);
        $message = $this->messageWith($space, $member, (string) $task->id, "Réparer l'ampli");

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'task',
                'target_id' => (string) $task->id,
                'label' => "Réparer l'ampli",
                'is_available' => true,
                'task' => [
                    'status' => 'in_progress',
                    'due_date' => '2026-12-23',
                    'assignees' => [
                        ['user_id' => (string) $bassist->id, 'display_name' => 'bassiste', 'profile_picture_url' => null],
                        ['user_id' => (string) $lea->id, 'display_name' => 'Léa', 'profile_picture_url' => null],
                    ],
                    'is_archived' => false,
                    'can_change_status' => true,
                ],
            ],
        ]));
    }

    public function test_an_archived_task_says_so_and_takes_no_status_change(): void
    {
        [$space, $member] = $this->band();
        $task = TaskFactory::new()->create([
            'bandSpace' => $space,
            'createdBy' => $member,
            'title' => 'Imprimer les setlists',
            'status' => TaskStatus::Done,
            'archiveDatetime' => new DateTimeImmutable('2026-12-19 10:00:00'),
        ]);
        $message = $this->messageWith($space, $member, (string) $task->id, 'Imprimer les setlists');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'task',
                'target_id' => (string) $task->id,
                'label' => 'Imprimer les setlists',
                'is_available' => true,
                'task' => [
                    'status' => 'done',
                    'due_date' => null,
                    'assignees' => [],
                    'is_archived' => true,
                    'can_change_status' => false,
                ],
            ],
        ]));
    }

    public function test_a_space_pending_deletion_takes_no_status_change(): void
    {
        [$space, $member] = $this->band();
        $space->deletionScheduledDatetime = new DateTimeImmutable('+20 days');
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $task = TaskFactory::new()->create(['bandSpace' => $space, 'createdBy' => $member, 'title' => 'Vider le local']);
        $message = $this->messageWith($space, $member, (string) $task->id, 'Vider le local');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'task',
                'target_id' => (string) $task->id,
                'label' => 'Vider le local',
                'is_available' => true,
                'task' => [
                    'status' => 'todo',
                    'due_date' => null,
                    'assignees' => [],
                    'is_archived' => false,
                    'can_change_status' => false,
                ],
            ],
        ]));
    }

    public function test_a_deleted_task_stays_a_chip(): void
    {
        [$space, $member] = $this->band();
        $goneId = Uuid::v4()->toRfc4122();
        $message = $this->messageWith($space, $member, $goneId, 'Ancienne tâche');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'task',
                'target_id' => $goneId,
                'label' => 'Ancienne tâche',
                'is_available' => false,
            ],
        ]));
    }

    public function test_a_task_of_another_band_space_stays_a_chip(): void
    {
        [$space, $member] = $this->band();
        $task = TaskFactory::new()->create(['bandSpace' => BandSpaceFactory::new(), 'createdBy' => $member, 'title' => 'Leur tâche']);
        $message = $this->messageWith($space, $member, (string) $task->id, 'Leur tâche');

        $this->client->loginUser($member);
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals($this->expectedList($space, $member, $message, [
            [
                'type' => 'task',
                'target_id' => (string) $task->id,
                'label' => 'Leur tâche',
                'is_available' => false,
            ],
        ]));
    }

    public function test_task_cards_cost_one_query_whatever_their_number(): void
    {
        [$space, $member] = $this->band();
        $assignees = [$this->bandMate($space, 'lea'), $this->bandMate($space, 'bassiste')];
        $tasks = [];
        foreach (range(1, 3) as $index) {
            $tasks[] = TaskFactory::new()->create([
                'bandSpace' => $space,
                'createdBy' => $member,
                'title' => 'Tâche ' . $index,
                'assignees' => new ArrayCollection($assignees),
            ]);
        }
        foreach (range(1, 10) as $index) {
            $message = MessageFactory::new([
                'thread' => $this->channelOf($space),
                'author' => $member,
                'content' => 'message ' . $index,
                'creationDatetime' => new \DateTimeImmutable(sprintf('2026-12-20 10:%02d:00', $index)),
            ])->create();
            foreach ($tasks as $task) {
                MessageAttachmentFactory::new(['message' => $message, 'targetType' => BandSpaceSearchResultType::Task, 'targetId' => (string) $task->id, 'label' => $task->title])->create();
            }
        }

        $this->client->loginUser($member);
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/band_spaces/' . $space->id . '/chat/messages');

        $this->assertResponseIsSuccessful();
        $taskCards = array_filter(
            array_merge(...array_column($this->getResponseAsArray()['member'], 'attachments')),
            static fn (array $card): bool => isset($card['task']) && count($card['task']['assignees']) === 2,
        );
        $this->assertCount(30, $taskCards);

        $profile = $this->client->getProfile();
        $this->assertNotFalse($profile, 'The profiler must be enabled to count the queries.');
        // Measured at 18 for this page of ten, four of them the two band mates' profiles loaded by the
        // membership check (#730): the titles are one query and the tasks with their assignees another,
        // whatever the page holds. A query per card would put this past forty.
        $this->assertLessThanOrEqual(
            19,
            $profile->getCollector('db')->getQueryCount(),
            'Task cards must cost one query for the tasks and their assignees, whatever the number of messages',
        );
    }

    /**
     * @return array{BandSpace, User}
     */
    private function band(): array
    {
        $space = BandSpaceFactory::new()->create();
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();

        return [$space, $member];
    }

    private function bandMate(BandSpace $space, string $username, ?string $stageName = null): User
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => $username, 'email' => $username . '@test.com']);
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $user, 'stageName' => $stageName])->create();

        return $user;
    }

    private function messageWith(BandSpace $space, User $author, string $taskId, string $label): Message
    {
        $message = MessageFactory::new([
            'thread' => $this->channelOf($space),
            'author' => $author,
            'content' => 'tu peux regarder ?',
            'creationDatetime' => new \DateTimeImmutable('2026-12-20 10:00:00'),
        ])->create();
        MessageAttachmentFactory::new([
            'message' => $message,
            'targetType' => BandSpaceSearchResultType::Task,
            'targetId' => $taskId,
            'label' => $label,
        ])->create();

        return $message;
    }

    private function channelOf(BandSpace $space): MessageThread
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(MessageThread::class)->findOneBy(['bandSpace' => (string) $space->id])
            ?? MessageThreadFactory::new()->forBandSpace($space)->create();
    }

    /**
     * @param list<array<string, mixed>> $attachments
     *
     * @return array<string, mixed>
     */
    private function expectedList(BandSpace $space, User $author, Message $message, array $attachments): array
    {
        return [
            '@context' => '/api/contexts/ChatMessage',
            '@id' => '/api/band_spaces/' . $space->id . '/chat/messages',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [[
                '@id' => '/api/chat_messages/id=' . $message->id . ';bandSpaceId=' . $space->id,
                '@type' => 'ChatMessage',
                'id' => (string) $message->id,
                'band_space_id' => (string) $space->id,
                'author_id' => (string) $author->id,
                'author_username' => $author->username,
                'author_display_name' => $author->username,
                'author_is_deleted' => false,
                'author_profile_picture_url' => null,
                'content' => 'tu peux regarder ?',
                'creation_datetime' => $message->creationDatetime->format('c'),
                'is_pinned' => false,
                'pinned_datetime' => null,
                'pinned_by_username' => null,
                'pinned_by_display_name' => null,
                'read_by_usernames' => [],
                'read_by_display_names' => [],
                'read_count' => 0,
                'reply_to' => null,
                'image' => null,
                'voice_note' => null,
                'poll' => null,
                'poll_result' => null,
                'is_deleted' => false,
                'update_datetime' => null,
                'editable_content' => 'tu peux regarder ?',
                'reactions' => [],
                'attachments' => $attachments,
            ]],
        ];
    }
}
