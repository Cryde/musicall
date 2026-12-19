<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The columns of a patch list, in order, as both the editor and the PDF name them (#1089). They used
 * to disagree: the PDF printed « Destination / Type » for a column the editor called « Micro », so a
 * band filled in one thing and the venue read another.
 *
 * Each direction's table takes the columns that belong to it, in this order, as the editor's
 * DIRECTION_LAYOUTS does. The editor mirrors this list in assets/js/constants/techRiderPatchColumns.js,
 * pinned by TechRiderPatchColumnsTest.
 */
enum TechRiderPatchColumn: string implements TranslatableInterface
{
    case Channel = 'channel';
    case Name = 'name';
    case Microphone = 'microphone';
    case Stand = 'stand';
    case PhantomPower = 'phantom_power';
    case MonitorType = 'monitor_type';
    case Routing = 'routing';
    case Colour = 'colour';

    /** In the rider's language on the PDF, which renders in it (#1498). */
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans(match ($this) {
            self::Channel => 'band_space.tech_rider.patch_column.channel',
            self::Name => 'band_space.tech_rider.patch_column.name',
            self::Microphone => 'band_space.tech_rider.patch_column.microphone',
            self::Stand => 'band_space.tech_rider.patch_column.stand',
            self::PhantomPower => 'band_space.tech_rider.patch_column.phantom_power',
            self::MonitorType => 'band_space.tech_rider.patch_column.monitor_type',
            self::Routing => 'band_space.tech_rider.patch_column.routing',
            self::Colour => 'band_space.tech_rider.patch_column.colour',
        }, [], null, $locale);
    }
}
