<?php declare(strict_types=1);

namespace App\Procedure\BandSpace;

use App\Entity\BandSpace\TechRiderItem;
use App\Entity\BandSpace\TechRiderPatchRow;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\BandSpaceRiderActivityType;
use App\Enum\BandSpace\TechRiderColour;
use App\Enum\BandSpace\TechRiderPatchDirection;
use App\Repository\BandSpace\TechRiderItemRepository;
use App\Repository\BandSpace\TechRiderPatchRowRepository;
use App\Service\BandSpace\BandSpaceActivityRecorder;
use App\Service\Text\OptionalText;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

readonly class TechRiderPatchListReplaceProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private TechRiderPatchRowRepository $patchRowRepository,
        private TechRiderItemRepository $itemRepository,
        private BandSpaceActivityRecorder $activityRecorder,
        private OptionalText $optionalText,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Swaps the item's rows for the ones given, and records the save, in one transaction.
     *
     * The transaction is the point. Without it the bulk delete commits on its own, and an insert
     * failing afterwards would leave the band with no patch list at all rather than the one they
     * started with. The payload is already known to be valid by the time this runs, so a failure
     * here means something infrastructural, which is exactly what a rollback is for.
     *
     * The activity row and the timestamp are written inside the same transaction rather than by
     * the caller afterwards. A second flush outside it could fail on its own and leave the grid
     * durably replaced with nothing in the feed to say who did it. Same shape as TaskMoveProcedure.
     *
     * It opens with the revision check (#1493), since the section and the stage plot both write this list.
     *
     * @param array<array-key, mixed> $inputs
     * @param array<array-key, mixed> $outputs
     * @param int $readRevision the rows revision the client last read
     */
    public function replace(TechRiderItem $item, array $inputs, array $outputs, int $readRevision, User $actor): void
    {
        // No flush inside: wrapInTransaction flushes for us once the callback returns, and
        // commits only if that succeeded.
        $isCurrent = $this->entityManager->wrapInTransaction(function () use ($item, $inputs, $outputs, $readRevision, $actor): bool {
            if (!$this->itemRepository->incrementRowsRevision($item, $readRevision)) {
                return false;
            }

            $this->patchRowRepository->deleteByItem($item);

            $rows = [
                ...$this->buildRows($item, $inputs, TechRiderPatchDirection::Input),
                ...$this->buildRows($item, $outputs, TechRiderPatchDirection::Output),
            ];

            // The rider is loaded with its rows fetch joined, so this collection still holds the
            // ones the bulk delete just removed. Resetting it is what stops the builder
            // serialising deleted rows back to the client. Safe to clear only because the
            // association has no orphanRemoval, which would turn this into a second delete of
            // every row. TechRiderItem::$patchRows records that.
            $item->patchRows->clear();
            foreach ($rows as $row) {
                $this->entityManager->persist($row);
                $item->patchRows->add($row);
            }

            $item->updateDatetime = $this->clock->now();

            $techRider = $item->techRider;
            // Autosaved on a debounce since #1089, so coalesced like rich text: one entry per member
            // and grid inside the window, or a session of typing would fill the feed. The entry
            // keeps the counts of the first save in that window.
            $this->activityRecorder->recordCoalesced(
                bandSpace: $techRider->bandSpace,
                module: BandSpaceModule::Rider,
                type: BandSpaceRiderActivityType::RiderPatchListUpdated,
                resourceId: (string) $item->id,
                actor: $actor,
                payload: [
                    'rider_name' => $techRider->name,
                    'title' => $item->title,
                    'input_count' => count($inputs),
                    'output_count' => count($outputs),
                ],
            );

            return true;
        });

        // Thrown once the transaction is over: thrown inside it, it would close the entity manager.
        if (!$isCurrent) {
            throw new ConflictHttpException('band_space.tech_rider.patch_list.stale');
        }
    }

    /**
     * @param array<array-key, mixed> $payloadRows
     * @return list<TechRiderPatchRow>
     */
    private function buildRows(TechRiderItem $item, array $payloadRows, TechRiderPatchDirection $direction): array
    {
        $rows = [];
        // array_values, so position always comes from the order rows appear in. A JSON object
        // with numeric keys deserialises into this property just as an array does, and reading
        // the keys would let a client set positions it is not supposed to control.
        foreach (array_values($payloadRows) as $position => $payloadRow) {
            /** @var array{channel: int, stereo?: bool, name?: string|null, microphone?: string|null, routing?: string|null, colour?: string|null, element_id?: string|null, suggestion?: string|null, stand?: string|null, phantom_power?: bool, monitor_type?: string|null} $payloadRow */
            $row = new TechRiderPatchRow();
            $row->item = $item;
            $row->direction = $direction;
            $row->channel = $payloadRow['channel'];
            $row->stereo = $payloadRow['stereo'] ?? false;
            $row->name = $this->optionalText->trimToNull($payloadRow['name'] ?? null);
            $row->microphone = $this->optionalText->trimToNull($payloadRow['microphone'] ?? null);
            $row->routing = $this->optionalText->trimToNull($payloadRow['routing'] ?? null);
            $row->colour = isset($payloadRow['colour']) ? TechRiderColour::from($payloadRow['colour']) : null;
            $row->elementId = $this->optionalText->trimToNull($payloadRow['element_id'] ?? null);
            $row->suggestion = $this->optionalText->trimToNull($payloadRow['suggestion'] ?? null);
            $row->stand = $this->optionalText->trimToNull($payloadRow['stand'] ?? null);
            $row->phantomPower = $payloadRow['phantom_power'] ?? false;
            $row->monitorType = $this->optionalText->trimToNull($payloadRow['monitor_type'] ?? null);
            $row->position = $position;

            $rows[] = $row;
        }

        return $rows;
    }
}
