<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The stage plot catalogue's sections: the instruments by family, then one section per other
 * category. Declared in the catalogue's order, which position() serves.
 */
enum TechRiderStagePlotFamily: string implements TranslatableInterface
{
    case Drums = 'drums';
    case Percussion = 'percussion';
    case Guitars = 'guitars';
    case Strings = 'strings';
    case Keys = 'keys';
    case Winds = 'winds';
    case Amps = 'amps';
    case Machines = 'machines';
    case Audio = 'audio';
    case Lighting = 'lighting';
    case Other = 'other';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Drums => 'tech_rider_stage_plot_family.drums',
            self::Percussion => 'tech_rider_stage_plot_family.percussion',
            self::Guitars => 'tech_rider_stage_plot_family.guitars',
            self::Strings => 'tech_rider_stage_plot_family.strings',
            self::Keys => 'tech_rider_stage_plot_family.keys',
            self::Winds => 'tech_rider_stage_plot_family.winds',
            self::Amps => 'tech_rider_stage_plot_family.amps',
            self::Machines => 'tech_rider_stage_plot_family.machines',
            self::Audio => 'tech_rider_stage_plot_family.audio',
            self::Lighting => 'tech_rider_stage_plot_family.lighting',
            self::Other => 'tech_rider_stage_plot_family.other',
        }, [], 'reference', $locale);
    }

    /** Where the section comes in the catalogue, from 0: its declaration order. */
    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** The category chip the family's icons are under: every instrument family is « Instruments ». */
    public function category(): TechRiderStagePlotIconCategory
    {
        return match ($this) {
            self::Drums,
            self::Percussion,
            self::Guitars,
            self::Strings,
            self::Keys,
            self::Winds,
            self::Amps,
            self::Machines => TechRiderStagePlotIconCategory::Instrument,
            self::Audio => TechRiderStagePlotIconCategory::Audio,
            self::Lighting => TechRiderStagePlotIconCategory::Lighting,
            self::Other => TechRiderStagePlotIconCategory::Other,
        };
    }
}
