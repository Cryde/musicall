<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Who brings a line of the backline (#1467). A venue reads the list for what it has to provide, so
 * the organiser is the default and the band marks what it brings itself.
 *
 * The editor mirrors the labels in assets/js/constants/techRiderBacklineColumns.js, pinned by
 * TechRiderBacklineColumnsTest.
 */
enum TechRiderBacklineProvider: string implements TranslatableInterface
{
    case Venue = 'venue';
    case Band = 'band';

    /** In the rider's language on the PDF, which renders in it (#1498). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Venue => 'band_space.tech_rider.backline_provider.venue',
            self::Band => 'band_space.tech_rider.backline_provider.band',
        }, [], null, $locale);
    }
}
