<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * « Couleur du faisceau » (#1540), the colour a light shines in 3D, apart from its « Couleur sur le
 * plan ». Mirrored by assets/js/stagePlot/beamColours.js, pinned by TechRiderStagePlotPaletteTest.
 */
enum TechRiderStagePlotBeamColour: string
{
    case WarmWhite = 'warm_white';
    case ColdWhite = 'cold_white';
    case Red = 'red';
    case Orange = 'orange';
    case Yellow = 'yellow';
    case Green = 'green';
    case Cyan = 'cyan';
    case Blue = 'blue';
    case Purple = 'purple';
    case Pink = 'pink';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
