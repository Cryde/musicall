<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\BandSpaceMember;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceSettingsActivityType;
use App\Enum\BandSpace\MembershipStatus;
use App\Event\BandSpaceMemberRemovedEvent;
use App\Repository\BandSpace\AgendaFeedTokenRepository;
use App\Repository\BandSpace\BandSpaceMembershipRepository;
use App\Repository\BandSpace\BandSpaceOpenedItemRepository;
use App\Security\BandSpace\BandSpaceAdminChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\Chat\ChatPollVoteRevoker;
use App\Service\BandSpace\PersonalRecurrenceDeactivator;
use App\Service\BandSpace\TaskAssignmentRevoker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * @implements ProcessorInterface<BandSpaceMember, void>
 */
readonly class BandSpaceMemberDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceAdminChecker $adminChecker,
        private BandSpaceMembershipRepository $bandSpaceMembershipRepository,
        private PersonalRecurrenceDeactivator $personalRecurrenceDeactivator,
        private TaskAssignmentRevoker $taskAssignmentRevoker,
        private ChatPollVoteRevoker $chatPollVoteRevoker,
        private AgendaFeedTokenRepository $agendaFeedTokenRepository,
        private BandSpaceOpenedItemRepository $openedItemRepository,
        private BandSpaceActivityRecorder $bandSpaceActivityRecorder,
        private Security $security,
        private EventDispatcherInterface $eventDispatcher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param BandSpaceMember $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        /** @var User $user */
        $user = $this->security->getUser();

        [$bandSpace] = $this->adminChecker->checkAdminForWrite((string) $uriVariables['bandSpaceId'], $user);

        $membership = $this->bandSpaceMembershipRepository->findOneByIdAndBandSpace(
            (string) $uriVariables['id'],
            $bandSpace
        );

        if (!$membership instanceof \App\Entity\BandSpace\BandSpaceMembership) {
            throw new NotFoundHttpException('band_space.member.not_found');
        }

        if ($membership->user->id === $user->id) {
            throw new ConflictHttpException('band_space.member.cannot_kick_self');
        }

        // One transaction: deactivating the personal recurrences drops their planned entries through a
        // bulk DQL delete that reaches the database immediately, while the membership and the files
        // detached alongside it wait for the flush. Unwrapped, a flush that failed would leave the
        // entries gone, their attachments orphaned and the member still in the band.
        $this->entityManager->wrapInTransaction(function () use ($bandSpace, $membership, $user): void {
            $membership->status = MembershipStatus::Kicked;
            $membership->leftDatetime = $this->clock->now();

            $this->personalRecurrenceDeactivator->deactivateForMember($membership, $user);
            $this->taskAssignmentRevoker->revokeForMember($membership, $user);
            $this->agendaFeedTokenRepository->deleteForMembership($membership);
            $this->openedItemRepository->deleteForMembership($membership);

            $this->bandSpaceActivityRecorder->record(
                bandSpace: $bandSpace,
                module: BandSpaceModule::Settings,
                type: BandSpaceSettingsActivityType::MemberRemoved,
                resourceId: $membership->user->id,
                actor: $user,
                payload: [
                    'target_user_id' => $membership->user->id,
                    'target_username' => $membership->user->username,
                ],
            );
        });

        // Best-effort notification dispatched after the commit (epic #689 contract).
        $this->eventDispatcher->dispatch(new BandSpaceMemberRemovedEvent($membership, $user));
        $this->chatPollVoteRevoker->revokeForMember($membership);
    }
}
