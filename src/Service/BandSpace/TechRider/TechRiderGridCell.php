<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

/**
 * A text cell of the rider's grids (patch list, backline), as the payload carries it.
 */
final class TechRiderGridCell
{
    /**
     * An empty cell in the grid arrives as "" and means the field was left blank, which is the
     * same thing as null. Storing both would make "has a microphone" two checks.
     */
    public static function trimToNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
