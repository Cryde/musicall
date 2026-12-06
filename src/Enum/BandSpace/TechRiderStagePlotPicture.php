<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * The pictures `npm run stage-plot-artwork` renders for every icon (#1462). The value is the
 * directory under TechRiderStagePlotIcon::IMAGE_DIRECTORY, and every picture of an icon carries the
 * icon's slug as its filename, with the extension of its format.
 */
enum TechRiderStagePlotPicture: string
{
    /** Seen from above in the light Plan's fill, with its soft shadow. The PDF prints this one. */
    case LightFill = 'plan/light';

    /** The dark Plan's fill, the same metres at half the pixels: it is only drawn on screens. */
    case DarkFill = 'plan/dark';

    /** The ink alone, as an alpha mask, filled with the element's colour where it is drawn. */
    case InkMask = 'plan/ink';

    /** The catalogue tile. */
    case Thumbnail = 'thumb';

    /** GD reads the light fill and the ink to print the PDF, so they stay PNGs; only browsers read the other two. */
    public function extension(): string
    {
        return match ($this) {
            self::LightFill, self::InkMask => 'png',
            self::DarkFill, self::Thumbnail => 'webp',
        };
    }
}
