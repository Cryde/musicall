<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace\TechRider;

use App\Service\BandSpace\TechRider\TechRiderStagePlotStacking;
use PHPUnit\Framework\TestCase;

/**
 * The order the PDF prints the plot in (#1526), the Plan's: drawingLevels() in stagePlotStacking.js
 * has the same cases.
 *
 * @phpstan-import-type StackedElement from TechRiderStagePlotStacking
 */
class TechRiderStagePlotStackingTest extends TestCase
{
    public function test_a_floor_element_prints_first_and_anything_on_nothing_above_it(): void
    {
        self::assertSame([0 => 1, 1 => 0], new TechRiderStagePlotStacking()->levels([
            self::element(),
            self::riser(),
        ]));
    }

    public function test_a_laptop_placed_before_its_table_prints_over_it(): void
    {
        self::assertSame([0 => 2, 1 => 1], new TechRiderStagePlotStacking()->levels([
            self::element(),
            self::table(),
        ]));
    }

    public function test_each_step_of_a_pile_prints_over_the_one_under_it(): void
    {
        self::assertSame([0 => 3, 1 => 2, 2 => 1, 3 => 0], new TechRiderStagePlotStacking()->levels([
            self::element(['x' => 4.1]),
            self::table(['width' => 0.56, 'depth' => 0.52]),
            self::table(),
            self::riser(),
        ]));
    }

    public function test_an_element_bigger_than_the_table_or_with_its_centre_off_it_keeps_its_level(): void
    {
        self::assertSame([0 => 1, 1 => 1, 2 => 1], new TechRiderStagePlotStacking()->levels([
            self::element(['width' => 2.0, 'depth' => 1.8]),
            self::element(['x' => 4.7]),
            self::table(),
        ]));
    }

    public function test_a_turned_table_carries_along_its_turned_length(): void
    {
        self::assertSame([0 => 1, 1 => 2], new TechRiderStagePlotStacking()->levels([
            self::table(['rotation' => 90]),
            self::element(['y' => 2.05]),
        ]));
        self::assertSame([0 => 1, 1 => 1], new TechRiderStagePlotStacking()->levels([
            self::table(['rotation' => 90]),
            self::element(['x' => 4.5]),
        ]));
    }

    public function test_two_alike_never_stand_on_each_other(): void
    {
        self::assertSame([0 => 1, 1 => 1], new TechRiderStagePlotStacking()->levels([
            self::table(),
            self::table(['x' => 4.3]),
        ]));
    }

    /**
     * A laptop, by default.
     *
     * @param array<string, float|int|bool> $values
     *
     * @return StackedElement
     */
    private static function element(array $values = []): array
    {
        return [...['x' => 4.0, 'y' => 1.5, 'width' => 0.32, 'depth' => 0.28, 'rotation' => 0, 'floor' => false, 'carries' => false], ...$values];
    }

    /**
     * @param array<string, float|int|bool> $values
     *
     * @return StackedElement
     */
    private static function table(array $values = []): array
    {
        return self::element(['width' => 1.2, 'depth' => 0.6, 'carries' => true, ...$values]);
    }

    /** @return StackedElement */
    private static function riser(): array
    {
        return self::element(['width' => 2.0, 'depth' => 2.0, 'floor' => true]);
    }
}
