<?php declare(strict_types=1);

namespace App\Tests\Unit\Validator\BandSpace\TechRider;

use App\Validator\BandSpace\TechRider\TechRiderBacklineRows;
use PHPUnit\Framework\TestCase;

/**
 * The backline editor repeats the server's limits, as the patch list editor does: see
 * TechRiderPatchLimitsTest for why the duplication is deliberate. This pins it against drift.
 */
class TechRiderBacklineLimitsTest extends TestCase
{
    private const string EDITOR_PATH = 'assets/js/components/BandSpace/TechRider/RiderBacklineEditor.vue';
    private const string GRID_PATH = 'assets/js/components/BandSpace/TechRider/RiderBacklineGrid.vue';
    private const string GRID_UTILS_PATH = 'assets/js/utils/backlineGrid.js';

    public function test_the_editor_row_cap_matches_the_constraint(): void
    {
        $this->assertSame(
            TechRiderBacklineRows::MAX_ROWS,
            $this->parseInt(self::EDITOR_PATH, '/const MAX_ROWS = (\d+)/'),
            sprintf('The row cap has drifted. Update %s and %s together.', self::EDITOR_PATH, TechRiderBacklineRows::class),
        );
    }

    public function test_the_quantity_range_matches_the_constraint(): void
    {
        $this->assertSame(
            [TechRiderBacklineRows::MIN_QUANTITY, TechRiderBacklineRows::MAX_QUANTITY],
            [
                $this->parseInt(self::GRID_UTILS_PATH, '/export const MIN_QUANTITY = (\d+)/'),
                $this->parseInt(self::GRID_UTILS_PATH, '/export const MAX_QUANTITY = (\d+)/'),
            ],
            sprintf('The quantity range has drifted. Update %s and %s together.', self::GRID_UTILS_PATH, TechRiderBacklineRows::class),
        );
    }

    public function test_the_grid_field_lengths_match_the_constraint(): void
    {
        preg_match('/const FIELD_LIMITS = \{([^}]+)}/', $this->read(self::GRID_PATH), $block);
        self::assertNotEmpty($block, sprintf('No FIELD_LIMITS declaration found in %s.', self::GRID_PATH));

        $found = [];
        preg_match_all('/(\w+):\s*(\d+)/', $block[1], $pairs, PREG_SET_ORDER);
        foreach ($pairs as $pair) {
            $found[$pair[1]] = (int) $pair[2];
        }

        $this->assertSame(
            [
                'name' => TechRiderBacklineRows::MAX_NAME_LENGTH,
                'note' => TechRiderBacklineRows::MAX_NOTE_LENGTH,
            ],
            $found,
            sprintf('The field lengths have drifted. Update %s and %s together.', self::GRID_PATH, TechRiderBacklineRows::class),
        );
    }

    private function parseInt(string $relativePath, string $pattern): int
    {
        preg_match($pattern, $this->read($relativePath), $matches);
        self::assertNotEmpty($matches, sprintf('Pattern %s matched nothing in %s.', $pattern, $relativePath));

        return (int) $matches[1];
    }

    private function read(string $relativePath): string
    {
        // tests/Unit/Validator/BandSpace/TechRider -> project root
        $path = \dirname(__DIR__, 5) . '/' . $relativePath;
        self::assertFileExists($path);

        $source = file_get_contents($path);
        self::assertIsString($source);

        return $source;
    }
}
