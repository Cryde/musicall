<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * Who brings a line of the backline (#1467). A venue reads the list for what it has to provide, so
 * the organiser is the default and the band marks what it brings itself.
 *
 * The editor mirrors the labels in assets/js/constants/techRiderBacklineColumns.js, pinned by
 * TechRiderBacklineColumnsTest.
 */
enum TechRiderBacklineProvider: string
{
    case Venue = 'venue';
    case Band = 'band';

    public function label(): string
    {
        return match ($this) {
            self::Venue => "L'organisateur",
            self::Band => 'Le groupe',
        };
    }
}
