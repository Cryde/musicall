<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\ApiResource\BandSpace\TechRider\Translation\RiderTranslations;
use App\ApiResource\BandSpace\TechRider\Translation\StagePlotTranslation;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderBacklineRow;
use App\Entity\BandSpace\TechRiderItem;
use App\Entity\BandSpace\TechRiderPatchRow;
use App\Enum\BandSpace\TechRiderDefaultItem;
use App\Enum\BandSpace\TechRiderItemType;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Service\Text\OptionalText;
use Doctrine\Common\Collections\Collection;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes a copied section in the language of its rider (#1521). The client says what the labels and rows the app
 * wrote become; the section titles are translated here, where they were written.
 */
readonly class TechRiderCopyTranslator
{
    public function __construct(
        private TranslatorInterface $translator,
        private OptionalText $optionalText,
    ) {
    }

    /**
     * Whether `$source` still holds everything `$translations` names. Saving a list replaces its rows, so an id it
     * no longer holds means the client read the rider before somebody's save.
     */
    public function matches(TechRider $source, RiderTranslations $translations): bool
    {
        $patchRowIds = [];
        $backlineRowIds = [];
        $plots = [];
        foreach ($source->items as $item) {
            array_push($patchRowIds, ...self::rowIds($item->patchRows));
            array_push($backlineRowIds, ...self::rowIds($item->backlineRows));
            if ($item->type === TechRiderItemType::StagePlot) {
                $plots[(string) $item->id] = $item->content ?? [];
            }
        }

        return array_diff(array_column($translations->patchRows, 'id'), $patchRowIds) === []
            && array_diff(array_column($translations->backlineRows, 'id'), $backlineRowIds) === []
            && array_all(
                $translations->stagePlots,
                static fn (StagePlotTranslation $plot): bool => isset($plots[$plot->itemId]) && self::plotMatches($plots[$plot->itemId], $plot),
            );
    }

    /** Only once matches() has found everything `$translations` names. */
    public function translate(TechRiderItem $source, TechRiderItem $copy, RiderTranslations $translations): void
    {
        $copy->title = $this->translatedTitle($source->title, $source->techRider->language, $copy->techRider->language);

        foreach ($translations->stagePlots as $plot) {
            if ($plot->itemId === (string) $source->id) {
                $copy->content = self::translatedPlot($copy->content ?? [], $plot);
            }
        }

        // The copier adds a copy's rows in its source's order, which is what pairs them.
        $patchRows = array_combine(self::rowIds($source->patchRows), $copy->patchRows->getValues());
        foreach ($translations->patchRows as $translation) {
            $row = $patchRows[$translation->id] ?? null;
            if ($row === null) {
                continue;
            }

            $row->name = $this->optionalText->trimToNull($translation->name) ?? $row->name;
            $row->microphone = $this->optionalText->trimToNull($translation->microphone) ?? $row->microphone;
            $row->stand = $this->optionalText->trimToNull($translation->stand) ?? $row->stand;
            $row->monitorType = $this->optionalText->trimToNull($translation->monitorType) ?? $row->monitorType;
        }

        $backlineRows = array_combine(self::rowIds($source->backlineRows), $copy->backlineRows->getValues());
        foreach ($translations->backlineRows as $translation) {
            $row = $backlineRows[$translation->id] ?? null;
            if ($row !== null) {
                $row->name = trim($translation->name);
            }
        }
    }

    /**
     * A title is the app's while it is exactly one the app gives: those of a new rider's sections, which « Ajouter
     * une section » gives too, and that of the free text it adds.
     */
    private function translatedTitle(string $title, TechRiderLanguage $from, TechRiderLanguage $to): string
    {
        $given = array_find(
            [...TechRiderDefaultItem::cases(), new TranslatableMessage('band_space.tech_rider.section_title.free_text')],
            fn (TechRiderDefaultItem|TranslatableMessage $candidate): bool => $candidate->trans($this->translator, $from->value) === $title,
        );

        return $given?->trans($this->translator, $to->value) ?? $title;
    }

    /**
     * @param Collection<int, TechRiderPatchRow>|Collection<int, TechRiderBacklineRow> $rows
     *
     * @return list<string>
     */
    private static function rowIds(Collection $rows): array
    {
        return array_map(static fn (TechRiderPatchRow|TechRiderBacklineRow $row): string => (string) $row->id, $rows->getValues());
    }

    /** @param array<mixed> $plot */
    private static function plotMatches(array $plot, StagePlotTranslation $translation): bool
    {
        return array_diff(array_column($translation->elements, 'id'), array_column($plot['elements'] ?? [], 'id')) === []
            && array_diff(array_column($translation->groups, 'id'), array_column($plot['groups'] ?? [], 'id')) === []
            && array_diff(array_column($translation->legend, 'index'), array_keys($plot['legend'] ?? [])) === [];
    }

    /**
     * @param array<mixed> $plot
     *
     * @return array<mixed>
     */
    private static function translatedPlot(array $plot, StagePlotTranslation $translation): array
    {
        foreach (['elements' => $translation->elements, 'groups' => $translation->groups] as $list => $labels) {
            $positions = array_flip(array_column($plot[$list] ?? [], 'id'));
            foreach ($labels as $label) {
                $position = $positions[$label->id];
                if ($label->label !== null) {
                    $plot[$list][$position]['label'] = $label->label;
                }
                if ($label->labelSide !== null) {
                    $plot[$list][$position]['label_side'] = $label->labelSide->value;
                }
            }
        }
        foreach ($translation->legend as $entry) {
            $plot['legend'][$entry->index]['label'] = $entry->label;
        }

        return $plot;
    }
}
