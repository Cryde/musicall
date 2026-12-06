<?php declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\Entity\BandSpace\TechRiderBacklineRow;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use App\Repository\BandSpace\TechRiderBacklineRowRepository;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\BandSpace\TechRider\TechRiderGridCell;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;

readonly class TechRiderBacklineReplaceProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TechRiderBacklineRowRepository $backlineRowRepository,
        private BandSpaceActivityRecorder $activityRecorder,
    ) {
    }

    /**
     * Swaps the item's backline rows for the ones given, and records the save, in one transaction,
     * for the reasons TechRiderPatchListReplaceProcedure gives.
     *
     * @param array<array-key, mixed> $payloadRows
     */
    public function replace(TechRiderItem $item, array $payloadRows, User $actor): void
    {
        $this->entityManager->wrapInTransaction(function () use ($item, $payloadRows, $actor): void {
            $this->backlineRowRepository->deleteByItem($item);

            // The fetch joined collection still holds the rows the bulk delete removed.
            $item->backlineRows->clear();
            foreach ($this->buildRows($item, $payloadRows) as $row) {
                $this->entityManager->persist($row);
                $item->backlineRows->add($row);
            }

            $item->updateDatetime = new DateTime();

            $techRider = $item->techRider;
            // Autosaved on a debounce, so coalesced like the patch list.
            $this->activityRecorder->recordCoalesced(
                bandSpace: $techRider->bandSpace,
                module: BandSpaceModule::Rider,
                type: BandSpaceRiderActivityType::RiderBacklineUpdated,
                resourceId: (string) $item->id,
                actor: $actor,
                payload: [
                    'rider_name' => $techRider->name,
                    'title' => $item->title,
                    'row_count' => count($payloadRows),
                ],
            );
        });
    }

    /**
     * @param array<array-key, mixed> $payloadRows
     * @return list<TechRiderBacklineRow>
     */
    private function buildRows(TechRiderItem $item, array $payloadRows): array
    {
        $rows = [];
        // array_values, so the position is the order rows arrive in, never a key the client chose.
        foreach (array_values($payloadRows) as $position => $payloadRow) {
            /** @var array{name: string, quantity?: int, provided_by?: string|null, note?: string|null, element_id?: string|null, suggestion?: string|null} $payloadRow */
            $row = new TechRiderBacklineRow();
            $row->item = $item;
            $row->name = trim($payloadRow['name']);
            $row->quantity = $payloadRow['quantity'] ?? 1;
            $row->providedBy = TechRiderBacklineProvider::tryFrom($payloadRow['provided_by'] ?? '') ?? TechRiderBacklineProvider::Venue;
            $row->note = TechRiderGridCell::trimToNull($payloadRow['note'] ?? null);
            $row->elementId = TechRiderGridCell::trimToNull($payloadRow['element_id'] ?? null);
            $row->suggestion = TechRiderGridCell::trimToNull($payloadRow['suggestion'] ?? null);
            $row->position = $position;

            $rows[] = $row;
        }

        return $rows;
    }
}
