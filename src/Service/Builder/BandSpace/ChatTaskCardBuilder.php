<?php declare(strict_types=1);

namespace App\Service\Builder\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Repository\BandSpace\TaskRepository;
use App\Service\BandSpace\BandSpaceMemberNames;
use App\Service\Builder\User\UserProfilePictureUrlBuilder;

/**
 * What a task card in the chat shows beyond its title (#1550), every card of a page at once in one
 * query for the tasks and their assignees.
 *
 * @phpstan-type TaskCard array{status: string, due_date: string|null, assignees: list<array{user_id: string, display_name: string, profile_picture_url: string|null}>, is_archived: bool, can_change_status: bool}
 */
readonly class ChatTaskCardBuilder
{
    public function __construct(
        private TaskRepository $taskRepository,
        private BandSpaceMemberNames $memberNames,
        private UserProfilePictureUrlBuilder $profilePictureUrlBuilder,
    ) {
    }

    /**
     * @param list<string> $taskIds lowercased, of tasks the reader can see
     *
     * @return array<string, TaskCard> lowercased task id => card
     */
    public function build(array $taskIds, BandSpace $bandSpace): array
    {
        if ($taskIds === []) {
            return [];
        }

        $bandSpaceId = (string) $bandSpace->id;
        // An archived task refuses writes (TaskWriteGuard), and so does a space pending deletion.
        $isWritable = !$bandSpace->isPendingDeletion();

        $cards = [];
        foreach ($this->taskRepository->findChatCardRows($taskIds, $bandSpaceId) as $row) {
            $taskId = mb_strtolower((string) $row['id']);
            $isArchived = $row['archiveDatetime'] !== null;
            $cards[$taskId] ??= [
                'status' => $row['status']->value,
                'due_date' => $row['dueDate']?->format('Y-m-d'),
                'assignees' => [],
                'is_archived' => $isArchived,
                'can_change_status' => $isWritable && !$isArchived,
            ];
            if ($row['assigneeId'] !== null) {
                $cards[$taskId]['assignees'][] = [
                    'user_id' => (string) $row['assigneeId'],
                    'display_name' => $this->memberNames->nameById($bandSpaceId, (string) $row['assigneeId'], (string) $row['assigneeUsername'], $row['assigneeDeletionDatetime'] !== null),
                    'profile_picture_url' => $this->profilePictureUrlBuilder->buildFromImageName($row['assigneePictureName']),
                ];
            }
        }

        return $cards;
    }
}
