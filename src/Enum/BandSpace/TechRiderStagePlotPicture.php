<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * The pictures `npm run stage-plot-artwork` renders for every icon (#1462). The value is the
 * directory under TechRiderStagePlotIcon::IMAGE_DIRECTORY, and every picture of an icon carries the
 * icon's slug as its filename.
 */
enum TechRiderStagePlotPicture: string
{
    /** Seen from above in the light Plan's fill, with its soft shadow. The PDF prints this one. */
    case LightFill = 'plan/light';
    case DarkFill = 'plan/dark';

    /** The ink alone, as an alpha mask, filled with the element's colour where it is drawn. */
    case InkMask = 'plan/ink';

    /** The catalogue tile. */
    case Thumbnail = 'thumb';
}
