<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * The icon picker's filter chips. The catalogue lists its icons by family, and each family
 * (TechRiderStagePlotFamily) is under one of these.
 */
enum TechRiderStagePlotIconCategory: string
{
    case Audio = 'audio';
    case Instrument = 'instrument';
    case Lighting = 'lighting';
    case Other = 'other';

    /** Served with the catalogue, so the four values live in one place. */
    public function hex(): string
    {
        return match ($this) {
            self::Audio => '#2563eb',
            self::Instrument => '#059669',
            self::Lighting => '#d97706',
            self::Other => '#64748b',
        };
    }
}
