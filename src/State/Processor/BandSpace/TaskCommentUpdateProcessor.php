<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Task\TaskCommentResource;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceTaskActivityType;
use App\Event\BandSpaceTaskMentionedEvent;
use App\Repository\BandSpace\TaskCommentRepository;
use App\Repository\BandSpace\TaskRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\TaskCommentMentionRecorder;
use App\Service\Builder\BandSpace\TaskCommentBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @implements ProcessorInterface<TaskCommentResource, TaskCommentResource>
 */
readonly class TaskCommentUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private TaskRepository $taskRepository,
        private TaskCommentRepository $taskCommentRepository,
        private TaskCommentMentionRecorder $mentionRecorder,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private TaskCommentBuilder $taskCommentBuilder,
        private Security $security,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param TaskCommentResource $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): TaskCommentResource
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $task = $this->taskRepository->findOneByIdAndBandSpace((string) $uriVariables['taskId'], $bandSpace);
        if (!$task instanceof \App\Entity\BandSpace\Task) {
            throw new NotFoundHttpException('band_space.task.not_found');
        }

        $comment = $this->taskCommentRepository->findOneByIdAndTask((string) $uriVariables['id'], $task);
        if (!$comment instanceof \App\Entity\BandSpace\TaskComment) {
            throw new NotFoundHttpException('band_space.task.comment.not_found');
        }

        if ($comment->author->id !== $user->id) {
            throw new AccessDeniedHttpException('band_space.task.comment.update_not_owner');
        }

        $previousContent = $comment->content;
        $comment->content = $data->content;
        $comment->updateDatetime = $this->clock->now();

        $this->bandSpaceActivityRecorder->record(
            bandSpace: $task->bandSpace,
            module: BandSpaceModule::Task,
            type: BandSpaceTaskActivityType::CommentEdited,
            resourceId: $task->id,
            actor: $user,
            payload: ['comment_id' => (string) $comment->id],
        );

        $newlyMentionedMembers = $this->mentionRecorder->recordNewMentions(
            $task,
            $user,
            $data->content,
            $previousContent,
        );

        $this->entityManager->flush();

        // Best-effort notification dispatched after the commit (epic #689 contract). Only the members
        // the edit brings in are told, and there is no participant fan-out: an edit is not a new
        // comment, so the thread must not be pinged again over one.
        if ($newlyMentionedMembers !== []) {
            $this->eventDispatcher->dispatch(new BandSpaceTaskMentionedEvent($comment, $newlyMentionedMembers));
        }

        return $this->taskCommentBuilder->buildItem($comment);
    }
}
