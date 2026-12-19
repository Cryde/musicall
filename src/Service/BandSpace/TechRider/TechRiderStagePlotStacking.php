<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

/**
 * What stands on what on the printed plot (#1526), by the rule carriersOf() in stagePlotStacking.js
 * applies to the Plan.
 *
 * @phpstan-type StackedElement array{x: float, y: float, width: float, depth: float, rotation: int, floor: bool, carries: bool}
 */
final class TechRiderStagePlotStacking
{
    /**
     * The level each element prints at, by its key, as drawingLevels() in stagePlotStacking.js.
     *
     * @param array<int, StackedElement> $elements the centre and the footprint in one unit
     *
     * @return array<int, int>
     */
    public static function levels(array $elements): array
    {
        // Largest first: whatever carries an element is larger than it, so its level is known by then.
        $keys = array_keys($elements);
        usort($keys, static fn (int $a, int $b): int => self::area($elements[$b]) <=> self::area($elements[$a]));

        $levels = [];
        foreach ($keys as $key) {
            $element = $elements[$key];
            if ($element['floor']) {
                $levels[$key] = 0;
                continue;
            }

            $level = 1;
            foreach ($elements as $carrierKey => $carrier) {
                if (self::standsOn($element, $carrier)) {
                    $level = max($level, $levels[$carrierKey] + 1);
                }
            }
            $levels[$key] = $level;
        }
        ksort($levels);

        return $levels;
    }

    /**
     * Its centre over the carrier's footprint, turned as CSS turns it, and smaller than it.
     *
     * @param StackedElement $element
     * @param StackedElement $carrier
     */
    private static function standsOn(array $element, array $carrier): bool
    {
        if (!$carrier['carries'] || self::area($element) >= self::area($carrier)) {
            return false;
        }

        $radians = deg2rad($carrier['rotation']);
        $dx = $element['x'] - $carrier['x'];
        $dy = $element['y'] - $carrier['y'];

        return abs($dx * cos($radians) + $dy * sin($radians)) <= $carrier['width'] / 2
            && abs(-$dx * sin($radians) + $dy * cos($radians)) <= $carrier['depth'] / 2;
    }

    /** @param StackedElement $element */
    private static function area(array $element): float
    {
        return $element['width'] * $element['depth'];
    }
}
