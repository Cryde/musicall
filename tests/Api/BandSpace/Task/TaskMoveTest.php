<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Task;

use App\Enum\BandSpace\TaskStatus;
use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\TaskRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\TaskFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class TaskMoveTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_move_task_cross_column(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $moved = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();
        $first = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 0])->create();
        $second = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 1])->create();

        $movedId = (string) $moved->id;
        $firstId = (string) $first->id;
        $secondId = (string) $second->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $movedId,
                'status' => 'in_progress',
                'positions' => [
                    ['id' => $firstId, 'position' => 0],
                    ['id' => $movedId, 'position' => 1],
                    ['id' => $secondId, 'position' => 2],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Task',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tasks/' . $movedId,
            '@type' => 'Task',
            'id' => $movedId,
            'band_space_id' => (string) $bandSpace->id,
            'title' => $moved->title,
            'text_version' => 1,
            'status' => 'in_progress',
            'priority' => 'normal',
            'created_by_id' => (string) $user->id,
            'created_by_username' => $user->username,
            'created_by_display_name' => $user->username,
            'assignees' => [],
            'position' => 1,
            'creation_datetime' => $moved->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $this->getResponseAsArray()['update_datetime'],
            'comment_count' => 0,
            'file_count' => 0,
        ]);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $this->assertSame(TaskStatus::InProgress, $taskRepo->find($movedId)->status);
        $this->assertSame(1, $taskRepo->find($movedId)->position);
        $this->assertSame(0, $taskRepo->find($firstId)->position);
        $this->assertSame(2, $taskRepo->find($secondId)->position);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findForResource($bandSpace, BandSpaceModule::Task, $moved->id);
        $this->assertCount(1, $activities);
        $this->assertSame('status_changed', $activities[0]->type);
        $this->assertSame(['from' => 'todo', 'to' => 'in_progress'], $activities[0]->payload);
    }

    public function test_move_task_same_column_no_status_change(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $taskA = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();
        $taskB = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 1])->create();

        $aId = (string) $taskA->id;
        $bId = (string) $taskB->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $aId,
                'status' => 'todo',
                'positions' => [
                    ['id' => $bId, 'position' => 0],
                    ['id' => $aId, 'position' => 1],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Task',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tasks/' . $aId,
            '@type' => 'Task',
            'id' => $aId,
            'band_space_id' => (string) $bandSpace->id,
            'title' => $taskA->title,
            'text_version' => 1,
            'status' => 'todo',
            'priority' => 'normal',
            'created_by_id' => (string) $user->id,
            'created_by_username' => $user->username,
            'created_by_display_name' => $user->username,
            'assignees' => [],
            'position' => 1,
            'creation_datetime' => $taskA->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $this->getResponseAsArray()['update_datetime'],
            'comment_count' => 0,
            'file_count' => 0,
        ]);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $this->assertSame(1, $taskRepo->find($aId)->position);
        $this->assertSame(0, $taskRepo->find($bId)->position);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $this->assertCount(0, $activityRepo->findForResource($bandSpace, BandSpaceModule::Task, $taskA->id));
    }

    public function test_move_task_to_done_sets_completed_datetime(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 0])->create();
        $taskId = (string) $task->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $taskId,
                'status' => 'done',
                'positions' => [['id' => $taskId, 'position' => 0]],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $moved = $taskRepo->find($taskId);
        $this->assertSame('2026-06-15 10:00:00', $moved->completedDatetime->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-15 10:00:00', $moved->updateDatetime->format('Y-m-d H:i:s'));
    }

    /**
     * The board cannot order a column it only partly holds, which is the case while a server-side
     * task filter is on. It sends no ordering at all then, and the task goes to the end of its new
     * column rather than taking a number one of the tasks it cannot see already holds.
     */
    public function test_move_task_without_positions_appends_to_the_destination_column(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $moved = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();
        $first = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 0])->create();
        $second = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 1])->create();

        $movedId = (string) $moved->id;
        $firstId = (string) $first->id;
        $secondId = (string) $second->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $movedId,
                'status' => 'in_progress',
                'positions' => [],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Task',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/tasks/' . $movedId,
            '@type' => 'Task',
            'id' => $movedId,
            'band_space_id' => (string) $bandSpace->id,
            'title' => $moved->title,
            'text_version' => 1,
            'status' => 'in_progress',
            'priority' => 'normal',
            'created_by_id' => (string) $user->id,
            'created_by_username' => $user->username,
            'created_by_display_name' => $user->username,
            'assignees' => [],
            'position' => 2,
            'creation_datetime' => $moved->creationDatetime->format(\DateTimeInterface::ATOM),
            'update_datetime' => $this->getResponseAsArray()['update_datetime'],
            'comment_count' => 0,
            'file_count' => 0,
        ]);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $this->assertSame(TaskStatus::InProgress, $taskRepo->find($movedId)->status);
        $this->assertSame(2, $taskRepo->find($movedId)->position);
        // The tasks already there keep their numbers: an append rewrites nothing else.
        $this->assertSame(0, $taskRepo->find($firstId)->position);
        $this->assertSame(1, $taskRepo->find($secondId)->position);
    }

    /**
     * A destination ordering that names only part of the column would renumber that part and
     * leave the rest holding the same numbers, which is the corruption the reorder guard stops.
     */
    public function test_move_task_rejects_a_partial_destination_column(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $moved = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();
        $first = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 0])->create();
        $hidden = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 1])->create();

        $movedId = (string) $moved->id;
        $firstId = (string) $first->id;
        $hiddenId = (string) $hidden->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $movedId,
                'status' => 'in_progress',
                'positions' => [
                    ['id' => $firstId, 'position' => 0],
                    ['id' => $movedId, 'position' => 1],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Les positions doivent couvrir exactement les tâches de cette colonne',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Les positions doivent couvrir exactement les tâches de cette colonne',
        ]);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $this->assertSame(TaskStatus::Todo, $taskRepo->find($movedId)->status);
        $this->assertSame(0, $taskRepo->find($movedId)->position);
        $this->assertSame(0, $taskRepo->find($firstId)->position);
        $this->assertSame(1, $taskRepo->find($hiddenId)->position);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $this->assertCount(0, $activityRepo->findForResource($bandSpace, BandSpaceModule::Task, $moved->id));
    }

    public function test_move_task_not_member(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create();
        $stranger = UserFactory::new()->create(['username' => 'stranger', 'email' => 'stranger@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner])->create();
        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $owner, 'status' => TaskStatus::Todo, 'position' => 0])->create();

        $this->client->loginUser($stranger);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => (string) $task->id,
                'status' => 'in_progress',
                'positions' => [
                    ['id' => (string) $task->id, 'position' => 0],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_move_task_invalid_status(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => (string) $task->id,
                'status' => 'archived',
                'positions' => [
                    ['id' => (string) $task->id, 'position' => 0],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_move_task_id_not_in_positions(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();
        $other = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 0])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => (string) $task->id,
                'status' => 'in_progress',
                'positions' => [
                    ['id' => (string) $other->id, 'position' => 0],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $this->assertSame(TaskStatus::Todo, $taskRepo->find((string) $task->id)->status);
        $this->assertSame(0, $taskRepo->find((string) $task->id)->position);
    }

    public function test_move_task_atomic_when_position_references_foreign_band_space(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $foreignBandSpace = BandSpaceFactory::new()->create();

        $moved = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::Todo, 'position' => 0])->create();
        $sibling = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'status' => TaskStatus::InProgress, 'position' => 0])->create();
        $foreign = TaskFactory::new(['bandSpace' => $foreignBandSpace, 'status' => TaskStatus::InProgress, 'position' => 5])->create();

        $movedId = (string) $moved->id;
        $siblingId = (string) $sibling->id;
        $foreignId = (string) $foreign->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $movedId,
                'status' => 'in_progress',
                'positions' => [
                    ['id' => $siblingId, 'position' => 0],
                    ['id' => $movedId, 'position' => 1],
                    ['id' => $foreignId, 'position' => 2],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $this->assertSame(TaskStatus::Todo, $taskRepo->find($movedId)->status);
        $this->assertSame(0, $taskRepo->find($movedId)->position);
        $this->assertSame(0, $taskRepo->find($siblingId)->position);
        $this->assertSame(5, $taskRepo->find($foreignId)->position);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $this->assertCount(0, $activityRepo->findForResource($bandSpace, BandSpaceModule::Task, $moved->id));
    }

    /**
     * Archiving demands a task be done, so a move back to todo would leave the archive holding
     * something it would have refused to take in. The board never renders an archived card as
     * draggable, which is why only a hand-crafted call reaches this.
     */
    public function test_move_an_archived_task_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $archived = TaskFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'status' => TaskStatus::Done,
            'position' => 3,
            'archiveDatetime' => new \DateTimeImmutable('2026-04-01 10:00:00'),
        ])->create();

        $archivedId = (string) $archived->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $archivedId,
                'status' => 'todo',
                'positions' => [
                    ['id' => $archivedId, 'position' => 0],
                ],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Une tâche archivée est en lecture seule, désarchive-la pour la modifier',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Une tâche archivée est en lecture seule, désarchive-la pour la modifier',
        ]);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $refreshed = $taskRepo->find($archivedId);
        $this->assertSame(TaskStatus::Done, $refreshed->status);
        $this->assertSame(3, $refreshed->position);
        $this->assertNotNull($refreshed->archiveDatetime);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $this->assertCount(0, $activityRepo->findForResource($bandSpace, BandSpaceModule::Task, $archivedId));
    }

    /**
     * The append form skips the column-membership check entirely, so the refusal cannot depend on
     * an ordering being sent.
     */
    public function test_move_an_archived_task_without_positions_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $archived = TaskFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'status' => TaskStatus::Done,
            'position' => 3,
            'archiveDatetime' => new \DateTimeImmutable('2026-04-01 10:00:00'),
        ])->create();

        $archivedId = (string) $archived->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/tasks/move',
            [
                'task_id' => $archivedId,
                'status' => 'in_progress',
                'positions' => [],
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Une tâche archivée est en lecture seule, désarchive-la pour la modifier',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Une tâche archivée est en lecture seule, désarchive-la pour la modifier',
        ]);

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        $taskRepo = self::getContainer()->get(TaskRepository::class);
        $refreshed = $taskRepo->find($archivedId);
        $this->assertSame(TaskStatus::Done, $refreshed->status);
        $this->assertSame(3, $refreshed->position);
        $this->assertNotNull($refreshed->archiveDatetime);
    }
}
