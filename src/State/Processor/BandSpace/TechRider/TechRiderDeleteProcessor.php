<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\TechRider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\BandSpace\TechRider;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Repository\BandSpace\TechRiderRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 *
 * Soft delete: sets archiveDatetime. TechRiderUnarchiveProcessor is what undoes it.
 *
 * A second archive returns 409. The codebase has no single convention for this:
 * SetlistDeleteProcessor succeeds silently, BandSpaceFileDeleteProcessor returns 404
 * because its lookup excludes archived rows. Neither fits here. Archived riders stay
 * readable (they are restored and duplicated from the archive), so 404 would be a lie,
 * and the unarchive direction has no sensible silent behaviour, so it must return 409.
 * Symmetry with that endpoint is what settles it: the two halves of the same toggle
 * should answer the same way when the state is already what you asked for.
 */
readonly class TechRiderDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private TechRiderRepository $techRiderRepository,
        private BandSpaceActivityRecorder $activityRecorder,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $techRider = $this->techRiderRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$techRider instanceof TechRider) {
            throw new NotFoundHttpException('band_space.tech_rider.not_found');
        }

        if ($techRider->isArchived()) {
            throw new ConflictHttpException('band_space.tech_rider.already_archived');
        }

        $techRider->archiveDatetime = $this->clock->now();

        $this->activityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Rider,
            type: BandSpaceRiderActivityType::RiderArchived,
            resourceId: (string) $techRider->id,
            actor: $user,
            payload: ['name' => $techRider->name],
        );

        $this->entityManager->flush();
    }
}
