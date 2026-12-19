<?php declare(strict_types=1);

namespace App\Enum\BandSpace;

/**
 * Where an element's label sits on the printed plot. The editor picks it so that no two labels
 * cover each other at the PDF's size, and stores it in the plot, so the print never depends on the
 * screen the plot was saved from.
 *
 * Declared in the order a crowded label tries them, LABEL_SIDES in stagePlot.js, which
 * TechRiderStagePlotLimitsTest pins.
 */
enum TechRiderStagePlotLabelSide: string
{
    case Below = 'below';
    case Above = 'above';
    case Right = 'right';
    case Left = 'left';

    /** Where an element's channels go first. OPPOSITE_SIDES in stagePlot.js, pinned by TechRiderStagePlotLimitsTest. */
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
