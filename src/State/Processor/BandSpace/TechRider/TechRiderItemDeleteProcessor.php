<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\TechRider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Security\BandSpace\TechRiderItemWriteChecker;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * @implements ProcessorInterface<mixed, void>
 *
 * A hard delete, unlike riders themselves. An item is one block of a document, not
 * a document, so there is nothing to restore it to and no archive view that would show it.
 * The confirmation lives in the UI.
 */
readonly class TechRiderItemDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TechRiderItemWriteChecker $itemWriteChecker,
        private BandSpaceActivityRecorder $activityRecorder,
        private Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace, $techRider, $item] = $this->itemWriteChecker->checkItemForWrite(
            (string) $uriVariables['bandSpaceId'],
            (string) $uriVariables['riderId'],
            (string) $uriVariables['id'],
            $user,
        );

        // Read before remove(): the activity outlives the row it points at, and relying on
        // the entity still being readable after removal is a bet on Doctrine internals.
        $itemId = (string) $item->id;
        $title = $item->title;

        // Positions are left with a hole rather than compacted. ORDER BY does not care, the
        // next item appends past MAX(position), and a reorder rewrites the whole set
        // anyway, so renumbering here would be work nobody reads.
        $this->entityManager->remove($item);

        $this->activityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Rider,
            type: BandSpaceRiderActivityType::RiderItemRemoved,
            resourceId: $itemId,
            actor: $user,
            payload: ['rider_name' => $techRider->name, 'title' => $title],
        );

        $this->entityManager->flush();
    }
}
