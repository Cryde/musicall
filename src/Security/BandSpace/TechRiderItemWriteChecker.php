<?php declare(strict_types=1);

namespace App\Security\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\User;
use App\Enum\BandSpace\TechRiderItemType;
use App\Repository\BandSpace\TechRiderRepository;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * A write on one section of a rider: member of a space that is not pending deletion, a rider of that
 * space that is not archived, and a section of that rider, of the type the endpoint writes.
 */
readonly class TechRiderItemWriteChecker
{
    public function __construct(
        private BandSpaceMemberChecker $memberChecker,
        private TechRiderRepository $techRiderRepository,
        private TechRiderWriteGuard $writeGuard,
    ) {
    }

    /**
     * @param TechRiderItemType|null $expected the only type the endpoint writes, or null for any
     *
     * @return array{0: BandSpace, 1: TechRider, 2: TechRiderItem}
     */
    public function checkItemForWrite(
        string $bandSpaceId,
        string $riderId,
        string $itemId,
        User $user,
        ?TechRiderItemType $expected = null,
    ): array {
        [$bandSpace] = $this->memberChecker->checkMemberForWrite($bandSpaceId, $user);

        $techRider = $this->techRiderRepository->findOneByIdAndBandSpace($riderId, $bandSpace);
        if (!$techRider instanceof TechRider) {
            throw new NotFoundHttpException('band_space.tech_rider.not_found');
        }

        $this->writeGuard->assertWritable($techRider);

        // The rider query fetch-joins its items, so no second query.
        $item = $techRider->items->findFirst(static fn (int|string $key, TechRiderItem $item): bool => $item->id === $itemId);
        if (!$item instanceof TechRiderItem) {
            throw new NotFoundHttpException('band_space.tech_rider.item.not_found');
        }

        if ($expected !== null && $item->type !== $expected) {
            throw new UnprocessableEntityHttpException(self::wrongTypeMessage($expected));
        }

        return [$bandSpace, $techRider, $item];
    }

    /**
     * Refuses a save built on an older copy of the item: the section editor and the stage plot both
     * write its rows, and the later save would silently drop what the other one added.
     */
    public function assertUnchangedSince(TechRiderItem $item, ?\DateTimeInterface $readDatetime, string $staleMessage): void
    {
        // Instants to the second: the stored column has no microseconds, the response never had any.
        if ($readDatetime?->getTimestamp() !== $item->updateDatetime?->getTimestamp()) {
            throw new ConflictHttpException($staleMessage);
        }
    }

    private static function wrongTypeMessage(TechRiderItemType $expected): string
    {
        return match ($expected) {
            TechRiderItemType::PatchList => 'band_space.tech_rider.item.patch_list_wrong_type',
            TechRiderItemType::Backline => 'band_space.tech_rider.item.backline_wrong_type',
            TechRiderItemType::StagePlot => 'band_space.tech_rider.item.stage_plot_wrong_type',
            default => throw new \LogicException(sprintf('No endpoint writes only a %s section.', $expected->value)),
        };
    }
}
