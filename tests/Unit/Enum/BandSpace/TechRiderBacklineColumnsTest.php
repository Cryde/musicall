<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderBacklineColumn;
use App\Enum\BandSpace\TechRiderBacklineProvider;
use App\Enum\BandSpace\TechRiderLanguage;
use App\Tests\Double\CatalogueTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The backline editor and the PDF must name the same columns and providers the same way, as
 * TechRiderPatchColumnsTest pins them for the patch list, in each language a rider is written in.
 */
class TechRiderBacklineColumnsTest extends TestCase
{
    private const string CONSTANTS_PATH = 'assets/js/constants/techRiderBacklineColumns.js';
    private const string EDITOR_CATALOGUE_PATH = 'assets/js/i18n/%s/band_space_tech_rider.json';

    public function test_the_editor_columns_match_the_enum_in_order(): void
    {
        $this->assertSame(
            array_map(static fn (TechRiderBacklineColumn $column): array => [$column->value, $column->trans(CatalogueTranslator::in('fr'))], TechRiderBacklineColumn::cases()),
            $this->pairs('BACKLINE_COLUMNS', 'field'),
            sprintf('The backline columns have drifted. Update %s and %s together.', self::CONSTANTS_PATH, TechRiderBacklineColumn::class),
        );
    }

    public function test_the_editor_providers_match_the_enum_in_order(): void
    {
        $this->assertSame(
            array_map(static fn (TechRiderBacklineProvider $provider): array => [$provider->value, $provider->trans(CatalogueTranslator::in('fr'))], TechRiderBacklineProvider::cases()),
            $this->pairs('BACKLINE_PROVIDERS', 'value'),
            sprintf('The backline providers have drifted. Update %s and %s together.', self::CONSTANTS_PATH, TechRiderBacklineProvider::class),
        );
    }

    #[DataProvider('locales')]
    public function test_the_pdf_names_the_columns_and_providers_as_the_editor_does(string $locale): void
    {
        $translator = CatalogueTranslator::in($locale);
        $editor = json_decode((string) file_get_contents(\dirname(__DIR__, 4) . '/' . sprintf(self::EDITOR_CATALOGUE_PATH, $locale)), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(
            array_map(static fn (TechRiderBacklineColumn $column): string => $editor['backline_column'][$column->value], TechRiderBacklineColumn::cases()),
            array_map(static fn (TechRiderBacklineColumn $column): string => $column->trans($translator), TechRiderBacklineColumn::cases()),
        );
        $this->assertSame(
            array_map(static fn (TechRiderBacklineProvider $provider): string => $editor['backline_provider'][$provider->value], TechRiderBacklineProvider::cases()),
            array_map(static fn (TechRiderBacklineProvider $provider): string => $provider->trans($translator), TechRiderBacklineProvider::cases()),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function locales(): iterable
    {
        foreach (TechRiderLanguage::cases() as $language) {
            yield $language->value => [$language->value];
        }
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
