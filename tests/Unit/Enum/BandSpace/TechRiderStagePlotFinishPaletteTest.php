<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderLanguage;
use App\Enum\BandSpace\TechRiderStagePlotFinish;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A finish the editor offers and the server refuses fails a save (#1537); one the server accepts and
 * the editor does not know draws as the model's own.
 */
class TechRiderStagePlotFinishPaletteTest extends TestCase
{
    private const string FINISHES_PATH = 'assets/js/stagePlot/finishes.js';
    private const string EDITOR_CATALOGUE_PATH = 'assets/js/i18n/%s/band_space_tech_rider.json';

    public function test_the_php_enum_and_the_javascript_finishes_hold_the_same_values(): void
    {
        $this->assertSame(
            TechRiderStagePlotFinish::values(),
            $this->finishesFromJavaScript(),
            sprintf('The stage plot finishes have drifted. Update %s and %s together, in the same order.', self::FINISHES_PATH, TechRiderStagePlotFinish::class),
        );
    }

    /** « Propriétés » names each finish `band_space_tech_rider.finish.<value>`, in every editor language. */
    #[DataProvider('locales')]
    public function test_the_editor_names_every_finish(string $locale): void
    {
        $editor = json_decode((string) file_get_contents($this->path(sprintf(self::EDITOR_CATALOGUE_PATH, $locale))), true, flags: JSON_THROW_ON_ERROR);

        foreach (TechRiderStagePlotFinish::values() as $value) {
            $this->assertNotEmpty($editor['finish'][$value] ?? null, "$locale: band_space_tech_rider.finish.$value");
        }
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
     * @return list<string>
     */
    private function finishesFromJavaScript(): array
    {
        $path = $this->path(self::FINISHES_PATH);
        self::assertFileExists($path);

        preg_match_all('/^\s*([a-z_]+): \{ colour:/m', (string) file_get_contents($path), $matches);

        // An empty parse would compare the enum with nothing and report a drift that is a broken regex.
        self::assertNotEmpty($matches[1], sprintf('No finish was parsed out of %s.', self::FINISHES_PATH));

        return $matches[1];
    }

    /** tests/Unit/Enum/BandSpace -> project root */
    private function path(string $relative): string
    {
        return \dirname(__DIR__, 4) . '/' . $relative;
    }
}
