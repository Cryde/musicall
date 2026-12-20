<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderLanguage;
use App\Enum\BandSpace\TechRiderStagePlotBeamColour;
use App\Enum\BandSpace\TechRiderStagePlotFinish;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A value the editor offers and the server refuses fails a save; one the server accepts and the editor
 * does not know draws as none: a finish (#1537) as the model's own, a beam colour (#1540) as the plan's.
 */
class TechRiderStagePlotPaletteTest extends TestCase
{
    private const string EDITOR_CATALOGUE_PATH = 'assets/js/i18n/%s/band_space_tech_rider.json';

    /**
     * The JavaScript mirror holds the enum's values in its order, and « Propriétés » names each one
     * `band_space_tech_rider.<namespace>.<value>` in every editor language.
     *
     * @param class-string<TechRiderStagePlotFinish|TechRiderStagePlotBeamColour> $enum
     */
    #[DataProvider('palettes')]
    public function test_the_editor_mirrors_and_names_every_value(string $enum, string $mirror, string $pattern, string $namespace): void
    {
        $path = $this->path($mirror);
        self::assertFileExists($path);
        preg_match_all($pattern, (string) file_get_contents($path), $matches);

        // An empty parse would compare the enum with nothing and report a drift that is a broken regex.
        self::assertNotEmpty($matches[1], sprintf('Nothing was parsed out of %s.', $mirror));
        $this->assertSame(
            $enum::values(),
            $matches[1],
            sprintf('The palette has drifted. Update %s and %s together, in the same order.', $mirror, $enum),
        );

        foreach (TechRiderLanguage::cases() as $language) {
            $editor = json_decode((string) file_get_contents($this->path(sprintf(self::EDITOR_CATALOGUE_PATH, $language->value))), true, flags: JSON_THROW_ON_ERROR);

            foreach ($enum::values() as $value) {
                $this->assertNotEmpty($editor[$namespace][$value] ?? null, "$language->value: band_space_tech_rider.$namespace.$value");
            }
        }
    }

    /**
     * @return iterable<string, array{class-string<TechRiderStagePlotFinish|TechRiderStagePlotBeamColour>, string, string, string}>
     */
    public static function palettes(): iterable
    {
        yield 'finish' => [TechRiderStagePlotFinish::class, 'assets/js/stagePlot/finishes.js', '/^\s*([a-z_]+): \{ colour:/m', 'finish'];
        yield 'beam colour' => [TechRiderStagePlotBeamColour::class, 'assets/js/stagePlot/beamColours.js', "/^\s*([a-z_]+): '#[0-9a-f]{6}'/m", 'beam_colour'];
    }

    /** tests/Unit/Enum/BandSpace -> project root */
    private function path(string $relative): string
    {
        return \dirname(__DIR__, 4) . '/' . $relative;
    }
}
