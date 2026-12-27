<?php declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\ApiResource\BandSpace\Task\TaskResource;
use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\Task;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceTaskActivityType;
use App\Enum\BandSpace\TaskPriority;
use App\Enum\BandSpace\TaskStatus;
use App\Event\BandSpaceTaskAssignedEvent;
use App\Exception\TranslatableHttpException;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\BandSpace\TaskCategoryRepository;
use App\Repository\UserRepository;
use App\Security\BandSpace\TaskWriteGuard;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\BandSpaceChangeSignal;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

readonly class TaskUpdateProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TaskCategoryRepository $taskCategoryRepository,
        private BandSpaceMembershipRepository $bandSpaceMembershipRepository,
        private UserRepository $userRepository,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private EventDispatcherInterface $eventDispatcher,
        private TaskWriteGuard $taskWriteGuard,
        private BandSpaceChangeSignal $changeSignal,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, mixed> $payload  raw merge-patch payload used to detect explicitly-sent fields
     */
    public function update(
        Task $task,
        array $payload,
        TaskResource $data,
        BandSpace $bandSpace,
        User $user,
    ): Task {
        $this->taskWriteGuard->assertWritableForPayload($task, $payload);
        $this->assertPositionIsNotWritable($payload);
        $this->refuseATextWriteFromAStaleCopy($task, $payload, $data->expectedTextVersion);

        $now = $this->clock->now();
        $oldTitle = $task->title;
        $oldDescription = $task->description;

        if (array_key_exists('title', $payload)) {
            $task->title = $data->title;
        }

        if (array_key_exists('description', $payload)) {
            $task->description = $data->description;
        }

        if ($task->title !== $oldTitle || $task->description !== $oldDescription) {
            ++$task->textVersion;
        }

        if (array_key_exists('status', $payload)) {
            $this->applyStatusChange($task, $data->status, $user, $now);
        }

        if (array_key_exists('priority', $payload)) {
            $task->priority = TaskPriority::from($data->priority);
        }

        if (array_key_exists('due_date', $payload)) {
            $this->applyDueDateChange($task, $data->dueDate, $user);
        }

        if (array_key_exists('category_id', $payload)) {
            $this->applyCategoryChange($task, $data->categoryId, $bandSpace, $user);
        }

        $addedAssignees = array_key_exists('assignee_ids', $payload)
            ? $this->applyAssigneesChange($task, $data->assignees, $payload['assignee_ids'], $bandSpace, $user)
            : [];

        if (array_key_exists('archived', $payload)) {
            $this->applyArchivedChange($task, (bool) $payload['archived'], $user, $now);
        }

        $task->updateDatetime = $now;

        $this->changeSignal->changed($bandSpace, BandSpaceModule::Task);

        $this->entityManager->flush();

        if ($addedAssignees !== []) {
            $this->eventDispatcher->dispatch(new BandSpaceTaskAssignedEvent($task, $user, $addedAssignees));
        }

        return $task;
    }

    /**
     * A position only means something next to the rest of its column. The reorder and move endpoints
     * take the whole column and prove the payload covers every task in it before writing a number,
     * which is what keeps two cards off the same index. A position sent to this endpoint carries no
     * such payload, so it could drop a task on an index another already holds, with nothing left to
     * reconcile them, and the board comes back scrambled for every member and stays that way.
     *
     * Refused rather than quietly dropped: nothing in the interface sends a position here, so anyone
     * who does is asking for a reorder and needs to hear that this is not where it happens.
     *
     * @param array<string, mixed> $payload
     */
    private function assertPositionIsNotWritable(array $payload): void
    {
        if (!array_key_exists('position', $payload)) {
            return;
        }

        throw new UnprocessableEntityHttpException('band_space.task.position_not_editable');
    }

    /**
     * Two members editing one task used to be last write wins (#588): a description typed for minutes
     * replaced the one somebody saved meanwhile, and neither of them knew. Optional, unlike the note
     * body, because the mobile app does not send a revision yet.
     *
     * Read and write are not atomic, so two saves within the same few milliseconds can both pass, as
     * with the note body (BandSpaceNoteUpdateProcessor).
     *
     * @param array<string, mixed> $payload
     */
    private function refuseATextWriteFromAStaleCopy(Task $task, array $payload, ?int $expectedTextVersion): void
    {
        if ($expectedTextVersion === null || $expectedTextVersion === $task->textVersion) {
            return;
        }
        if (!array_key_exists('title', $payload) && !array_key_exists('description', $payload)) {
            return;
        }

        throw new ConflictHttpException(
            'band_space.task.version_conflict'
        );
    }

    private function applyStatusChange(Task $task, string $newStatus, User $user, DateTimeImmutable $now): void
    {
        $oldStatus = $task->status->value;
        if ($oldStatus === $newStatus) {
            return;
        }

        $task->status = TaskStatus::from($newStatus);
        $task->completedDatetime = $task->status === TaskStatus::Done ? $now : null;
        $this->bandSpaceActivityRecorder->record(
            bandSpace: $task->bandSpace,
            module: BandSpaceModule::Task,
            type: BandSpaceTaskActivityType::StatusChanged,
            resourceId: $task->id,
            actor: $user,
            payload: ['from' => $oldStatus, 'to' => $newStatus],
        );
    }

    private function applyDueDateChange(Task $task, ?string $newDueDate, User $user): void
    {
        $oldDueDate = $task->dueDate?->format('Y-m-d');
        if ($oldDueDate === $newDueDate) {
            return;
        }

        $task->dueDate = $newDueDate !== null ? new DateTimeImmutable($newDueDate) : null;
        $this->bandSpaceActivityRecorder->record(
            bandSpace: $task->bandSpace,
            module: BandSpaceModule::Task,
            type: BandSpaceTaskActivityType::DueDateChanged,
            resourceId: $task->id,
            actor: $user,
            payload: ['from' => $oldDueDate, 'to' => $newDueDate],
        );
    }

    private function applyCategoryChange(Task $task, ?string $newCategoryId, BandSpace $bandSpace, User $user): void
    {
        $oldCategoryId = $task->category instanceof \App\Entity\BandSpace\TaskCategory ? (string) $task->category->id : null;
        if ($newCategoryId !== null) {
            $category = $this->taskCategoryRepository->findOneByIdAndBandSpace($newCategoryId, $bandSpace);
            if (!$category instanceof \App\Entity\BandSpace\TaskCategory) {
                throw new NotFoundHttpException('band_space.task.category.not_found');
            }
            $task->category = $category;
        } else {
            $task->category = null;
        }
        if ($oldCategoryId === $newCategoryId) {
            return;
        }

        $this->bandSpaceActivityRecorder->record(
            bandSpace: $task->bandSpace,
            module: BandSpaceModule::Task,
            type: BandSpaceTaskActivityType::CategoryChanged,
            resourceId: $task->id,
            actor: $user,
            payload: ['from' => $oldCategoryId, 'to' => $newCategoryId],
        );
    }

    /**
     * @param array<int, array{id: string, username: string}> $currentAssignees
     * @param string[] $newAssigneeIds
     * @return User[] the newly-added assignees
     */
    private function applyAssigneesChange(
        Task $task,
        array $currentAssignees,
        array $newAssigneeIds,
        BandSpace $bandSpace,
        User $user,
    ): array {
        $oldIds = array_map(fn(array $a): string => $a['id'], $currentAssignees);
        $added = array_diff($newAssigneeIds, $oldIds);
        $removed = array_diff($oldIds, $newAssigneeIds);
        $addedUsers = [];

        foreach ($removed as $removedId) {
            foreach ($task->assignees as $assignee) {
                if ((string) $assignee->id === $removedId) {
                    $task->assignees->removeElement($assignee);
                    $this->bandSpaceActivityRecorder->record(
                        bandSpace: $task->bandSpace,
                        module: BandSpaceModule::Task,
                        type: BandSpaceTaskActivityType::AssigneeRemoved,
                        resourceId: $task->id,
                        actor: $user,
                        payload: [
                            'assignee_id' => $assignee->id,
                            'assignee_username' => $assignee->username,
                        ],
                    );
                    break;
                }
            }
        }

        foreach ($added as $addedId) {
            $assignee = $this->userRepository->find($addedId);
            if (!$assignee instanceof \App\Entity\User) {
                throw new TranslatableHttpException(
                    Response::HTTP_BAD_REQUEST,
                    'band_space.task.assignee.not_found',
                    ['id' => (string) $addedId],
                );
            }

            $membership = $this->bandSpaceMembershipRepository->findMembership($bandSpace, $assignee);
            if (!$membership instanceof \App\Entity\BandSpace\BandSpaceMembership) {
                throw new TranslatableHttpException(
                    Response::HTTP_BAD_REQUEST,
                    'band_space.task.assignee.not_member',
                    ['username' => $assignee->username],
                );
            }

            $task->assignees->add($assignee);
            $addedUsers[] = $assignee;
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $task->bandSpace,
                module: BandSpaceModule::Task,
                type: BandSpaceTaskActivityType::AssigneeAdded,
                resourceId: $task->id,
                actor: $user,
                payload: [
                    'assignee_id' => $assignee->id,
                    'assignee_username' => $assignee->username,
                ],
            );
        }

        return $addedUsers;
    }

    private function applyArchivedChange(Task $task, bool $archived, User $user, DateTimeImmutable $now): void
    {
        if ($archived) {
            if ($task->archiveDatetime instanceof \DateTimeImmutable) {
                return;
            }
            if ($task->status !== TaskStatus::Done) {
                throw new UnprocessableEntityHttpException('band_space.task.archive_requires_done');
            }
            $task->archiveDatetime = $now;
            $this->bandSpaceActivityRecorder->record(
                bandSpace: $task->bandSpace,
                module: BandSpaceModule::Task,
                type: BandSpaceTaskActivityType::TaskArchived,
                resourceId: $task->id,
                actor: $user,
            );

            return;
        }

        if (!$task->archiveDatetime instanceof \DateTimeImmutable) {
            return;
        }
        $task->archiveDatetime = null;
        $this->bandSpaceActivityRecorder->record(
            bandSpace: $task->bandSpace,
            module: BandSpaceModule::Task,
            type: BandSpaceTaskActivityType::TaskUnarchived,
            resourceId: $task->id,
            actor: $user,
        );
    }
}
