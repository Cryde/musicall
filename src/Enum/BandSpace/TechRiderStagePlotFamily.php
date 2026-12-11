<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * The stage plot catalogue's sections: the instruments by family, then one section per other
 * category. Declared in the catalogue's order, which position() serves.
 */
enum TechRiderStagePlotFamily: string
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

    public function label(): string
    {
        return match ($this) {
            self::Drums => 'Batterie',
            self::Percussion => 'Percussions',
            self::Guitars => 'Guitares et basses',
            self::Strings => 'Cordes',
            self::Keys => 'Claviers',
            self::Winds => 'Vents',
            self::Amps => 'Amplis et effets',
            self::Machines => 'Machines et DJ',
            self::Audio => 'Son',
            self::Lighting => 'Lumière',
            self::Other => 'Divers',
        };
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
