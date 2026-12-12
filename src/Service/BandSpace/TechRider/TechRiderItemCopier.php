<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderBacklineRow;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\BandSpace\TechRiderPatchRow;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Deep copies one section into a rider: what duplicating a rider and « Copier depuis un autre rider »
 * (#1497) both do, so the two cannot drift.
 */
readonly class TechRiderItemCopier
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * What a copy means differs per item type, and each answer here is deliberate:
     *
     * - `content` carries the body of a Text, Contacts or StagePlot item. PHP arrays are value
     *   types, so this assignment is already a copy; there is no shared reference to worry about
     *   once it is written back to its own JSON column.
     * - `file` copies the **reference**, never the file. A rider's document item points at
     *   something already in the band's files, so copying it must not duplicate a 40MB PDF, must
     *   not touch the storage quota, and must leave one copy of the diagram to keep current.
     * - `patchRows` and `backlineRows` are real rows in their own tables, so they are the one part
     *   that genuinely has to be recreated. Their `rowsRevision` is left at 0: the copy's rows have
     *   never been saved.
     *
     * A Contacts item needs nothing beyond its content: it holds no member data at all and renders
     * from the roster on every read, so the copy is correct the moment it exists.
     */
    public function copy(TechRiderItem $source, TechRider $rider, int $position): TechRiderItem
    {
        $copy = new TechRiderItem();
        $copy->techRider = $rider;
        $copy->type = $source->type;
        $copy->title = $source->title;
        $copy->isIncluded = $source->isIncluded;
        $copy->content = $source->content;
        $copy->file = $source->file;
        $copy->position = $position;

        $this->entityManager->persist($copy);
        $rider->items->add($copy);

        foreach ($source->patchRows as $sourceRow) {
            $rowCopy = new TechRiderPatchRow();
            $rowCopy->item = $copy;
            $rowCopy->direction = $sourceRow->direction;
            $rowCopy->channel = $sourceRow->channel;
            $rowCopy->name = $sourceRow->name;
            $rowCopy->microphone = $sourceRow->microphone;
            $rowCopy->routing = $sourceRow->routing;
            $rowCopy->stereo = $sourceRow->stereo;
            $rowCopy->colour = $sourceRow->colour;
            // A plot copied with it keeps its element ids, so the link holds; with no such element in
            // the rider, the link points at nothing, which the PDF and the grid both ignore.
            $rowCopy->elementId = $sourceRow->elementId;
            $rowCopy->suggestion = $sourceRow->suggestion;
            $rowCopy->stand = $sourceRow->stand;
            $rowCopy->phantomPower = $sourceRow->phantomPower;
            $rowCopy->monitorType = $sourceRow->monitorType;
            $rowCopy->position = $sourceRow->position;

            $this->entityManager->persist($rowCopy);
            $copy->patchRows->add($rowCopy);
        }

        foreach ($source->backlineRows as $sourceRow) {
            $rowCopy = new TechRiderBacklineRow();
            $rowCopy->item = $copy;
            $rowCopy->name = $sourceRow->name;
            $rowCopy->quantity = $sourceRow->quantity;
            $rowCopy->providedBy = $sourceRow->providedBy;
            $rowCopy->note = $sourceRow->note;
            $rowCopy->elementId = $sourceRow->elementId;
            $rowCopy->suggestion = $sourceRow->suggestion;
            $rowCopy->position = $sourceRow->position;

            $this->entityManager->persist($rowCopy);
            $copy->backlineRows->add($rowCopy);
        }

        return $copy;
    }
}
