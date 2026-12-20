<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * « Finition » (#1537), the gear's own colour in 3D, where TechRiderColour is a code on the plan.
 * Mirrored by assets/js/stagePlot/finishes.js, pinned by TechRiderStagePlotPaletteTest.
 */
enum TechRiderStagePlotFinish: string
{
    case Black = 'black';
    case White = 'white';
    case Cream = 'cream';
    case Grey = 'grey';
    case Silver = 'silver';
    case Red = 'red';
    case Blue = 'blue';
    case Green = 'green';
    case NaturalWood = 'natural_wood';
    case DarkWood = 'dark_wood';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
