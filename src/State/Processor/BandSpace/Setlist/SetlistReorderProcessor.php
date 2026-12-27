<?php declare(strict_types=1);

namespace App\State\Processor\BandSpace\Setlist;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\BandSpace\Setlist\SetlistReorder;
use App\Entity\BandSpace\Setlist;
use App\Entity\BandSpace\SetlistItem;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceSetlistActivityType;
use App\Exception\TranslatableHttpException;
use App\Repository\BandSpace\SetlistItemRepository;
use App\Repository\BandSpace\SetlistRepository;
use App\Security\BandSpace\BandSpaceMemberChecker;
use App\Security\BandSpace\SetlistWriteGuard;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * @implements ProcessorInterface<SetlistReorder, void>
 */
readonly class SetlistReorderProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceMemberChecker $memberChecker,
        private SetlistWriteGuard $setlistWriteGuard,
        private SetlistRepository $setlistRepository,
        private SetlistItemRepository $itemRepository,
        private BandSpaceActivityRecorder $activityRecorder,
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param SetlistReorder $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException();
        }

        [$bandSpace] = $this->memberChecker->checkMemberForWrite((string) $uriVariables['bandSpaceId'], $user);

        $setlist = $this->setlistRepository->findOneByIdAndBandSpace((string) $uriVariables['id'], $bandSpace);
        if (!$setlist instanceof Setlist) {
            throw new NotFoundHttpException('band_space.setlist.not_found');
        }

        $this->setlistWriteGuard->assertWritable($setlist);

        $requestedIds = array_column($data->positions, 'id');
        $foundItems = $this->itemRepository->findByIdsAndSetlist($requestedIds, $setlist);
        $foundIds = array_map(fn (SetlistItem $item): string => (string) $item->id, $foundItems);

        $missingIds = array_diff($requestedIds, $foundIds);
        if (count($missingIds) > 0) {
            throw new TranslatableHttpException(
                Response::HTTP_BAD_REQUEST,
                'band_space.setlist.item.not_found_in_setlist',
                ['id' => (string) reset($missingIds)],
            );
        }

        // Reorder must cover every item in the setlist (no partial reorders).
        if (count($foundItems) !== $setlist->items->count()) {
            throw new UnprocessableEntityHttpException('band_space.setlist.reorder_incomplete');
        }

        $this->itemRepository->bulkUpdatePositions($data->positions);

        $this->activityRecorder->record(
            bandSpace: $bandSpace,
            module: BandSpaceModule::Setlist,
            type: BandSpaceSetlistActivityType::SetlistItemReordered,
            resourceId: (string) $setlist->id,
            actor: $user,
            payload: ['count' => count($data->positions)],
        );

        // Its running order is what a setlist is, so changing it is changing the setlist, and is what
        // makes it come up among the palette's recents before a gig (#1046).
        $setlist->updateDatetime = $this->clock->now();
        $this->entityManager->flush();
    }
}
