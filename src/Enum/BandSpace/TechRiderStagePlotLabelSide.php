<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * Where an element's label sits on the printed plot. The editor picks it so that no two labels
 * cover each other at the PDF's size, and stores it in the plot, so the print never depends on the
 * screen the plot was saved from.
 */
enum TechRiderStagePlotLabelSide: string
{
    case Below = 'below';
    case Above = 'above';
    case Left = 'left';
    case Right = 'right';

    public function opposite(): self
    {
        return match ($this) {
            self::Below => self::Above,
            self::Above => self::Below,
            self::Left => self::Right,
            self::Right => self::Left,
        };
    }
}
