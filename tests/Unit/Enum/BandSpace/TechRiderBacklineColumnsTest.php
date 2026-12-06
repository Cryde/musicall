<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderBacklineColumn;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use PHPUnit\Framework\TestCase;

/**
 * The backline editor and the PDF must name the same columns and providers the same way, as
 * TechRiderPatchColumnsTest pins them for the patch list.
 */
class TechRiderBacklineColumnsTest extends TestCase
{
    private const string CONSTANTS_PATH = 'assets/js/constants/techRiderBacklineColumns.js';

    public function test_the_editor_columns_match_the_enum_in_order(): void
    {
        $this->assertSame(
            array_map(static fn (TechRiderBacklineColumn $column): array => [$column->value, $column->label()], TechRiderBacklineColumn::cases()),
            $this->pairs('BACKLINE_COLUMNS', 'field'),
            sprintf('The backline columns have drifted. Update %s and %s together.', self::CONSTANTS_PATH, TechRiderBacklineColumn::class),
        );
    }

    public function test_the_editor_providers_match_the_enum_in_order(): void
    {
        $this->assertSame(
            array_map(static fn (TechRiderBacklineProvider $provider): array => [$provider->value, $provider->label()], TechRiderBacklineProvider::cases()),
            $this->pairs('BACKLINE_PROVIDERS', 'value'),
            sprintf('The backline providers have drifted. Update %s and %s together.', self::CONSTANTS_PATH, TechRiderBacklineProvider::class),
        );
    }

    /**
     * @return list<array{string, string}>
     */
    private function pairs(string $constant, string $keyName): array
    {
        preg_match(sprintf('/%s = Object\.freeze\(\[(.+?)]\)/s', $constant), $this->source(), $block);
        self::assertNotEmpty($block, sprintf('No %s declaration found in %s.', $constant, self::CONSTANTS_PATH));

        // A label is single quoted, or double quoted when it holds an apostrophe (« L'organisateur »).
        preg_match_all(sprintf('/%s: \'(\w+)\', label: (?:\'([^\']+)\'|"([^"]+)")/', $keyName), $block[1], $matches, PREG_SET_ORDER);

        return array_map(static fn (array $match): array => [$match[1], ($match[3] ?? '') !== '' ? $match[3] : $match[2]], $matches);
    }

    private function source(): string
    {
        // tests/Unit/Enum/BandSpace -> project root
        $path = \dirname(__DIR__, 4) . '/' . self::CONSTANTS_PATH;
        self::assertFileExists($path);
        $source = file_get_contents($path);
        self::assertIsString($source);

        return $source;
    }
}
