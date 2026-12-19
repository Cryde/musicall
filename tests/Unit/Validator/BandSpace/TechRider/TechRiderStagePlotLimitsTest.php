<?php declare(strict_types=1);

namespace App\Tests\Unit\Validator\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotLabelSide;
use App\Service\BandSpace\TechRider\TechRiderStagePlotPrintLayout;
use App\Validator\BandSpace\TechRider\TechRiderStagePlot;
use PHPUnit\Framework\TestCase;

/**
 * The stage plot editor repeats the server's limits so a control can refuse a value where the user
 * is looking rather than after a round trip: the element cap greys out placement, the size ranges
 * bound the stage fields, the rotations fill a button group. An element's own size range is served
 * with the catalogue, as `size_ranges`.
 *
 * Duplicated on purpose, for the same reason as the colour palette and the patch list limits: the
 * numbers are PHP constants, so changing them is a deploy and the bundle rebuilds in the same
 * deploy, which makes an endpoint pure overhead. Drift is the risk, and drift is what this pins.
 */
class TechRiderStagePlotLimitsTest extends TestCase
{
    private const string CONSTANTS_PATH = 'assets/js/constants/stagePlot.js';

    /**
     * @return array<string, int|float>
     */
    public static function expectedNumbers(): array
    {
        return [
            'STAGE_PLOT_SCHEMA_VERSION' => TechRiderStagePlot::SCHEMA_VERSION,
            'MAX_ELEMENTS' => TechRiderStagePlot::MAX_ELEMENTS,
            'MAX_LEGEND_ENTRIES' => TechRiderStagePlot::MAX_LEGEND_ENTRIES,
            'MAX_LABEL_LENGTH' => TechRiderStagePlot::MAX_LABEL_LENGTH,
            'MAX_GROUPS' => TechRiderStagePlot::MAX_GROUPS,
            'MIN_ASPECT_RATIO' => TechRiderStagePlot::MIN_ASPECT_RATIO,
            'MAX_ASPECT_RATIO' => TechRiderStagePlot::MAX_ASPECT_RATIO,
            'MIN_STAGE_WIDTH' => TechRiderStagePlot::MIN_STAGE_WIDTH,
            'MAX_STAGE_WIDTH' => TechRiderStagePlot::MAX_STAGE_WIDTH,
            'DEFAULT_STAGE_WIDTH' => TechRiderStagePlot::DEFAULT_STAGE_WIDTH,
            'DEFAULT_ASPECT_RATIO' => TechRiderStagePlot::DEFAULT_ASPECT_RATIO,
            'SIZE_STEP' => TechRiderStagePlot::SIZE_STEP,
            'LEGACY_RISER_PERCENT' => TechRiderStagePlot::LEGACY_RISER_PERCENT,
            // Not limits but geometry: the editor decides each label's side at the printed size, and
            // draws a resizable element's outline as the PDF does, so a drift here prints labels over each other.
            'PDF_MAX_WIDTH_MM' => TechRiderStagePlotPrintLayout::MAX_WIDTH_MM,
            'PDF_MAX_HEIGHT_MM' => TechRiderStagePlotPrintLayout::MAX_HEIGHT_MM,
            'PDF_LABEL_FONT_SIZE_MM' => TechRiderStagePlotPrintLayout::LABEL_FONT_SIZE_MM,
            'PDF_LABEL_GAP_MM' => TechRiderStagePlotPrintLayout::LABEL_GAP_MM,
            'PDF_FRONT_BAR_MM' => TechRiderStagePlotPrintLayout::FRONT_BAR_MM,
            'RESIZABLE_OUTLINE_METRES' => TechRiderStagePlotPrintLayout::RESIZABLE_OUTLINE_METRES,
            // The editor measures a label with these to choose its side, the PDF its channel boxes.
            'LABEL_CHARACTER_EM' => TechRiderStagePlotPrintLayout::LABEL_CHARACTER_EM,
            'LABEL_LINE_HEIGHT' => TechRiderStagePlotPrintLayout::LABEL_LINE_HEIGHT,
        ];
    }

    public function test_the_editor_limits_match_the_constraint(): void
    {
        $source = $this->read();

        $found = [];
        foreach (array_keys(self::expectedNumbers()) as $name) {
            preg_match('/export const ' . $name . ' = ([0-9.]+)/', $source, $matches);
            // Guards against a renamed export silently comparing against zero and reporting a
            // drift that is really a rename.
            self::assertNotEmpty($matches, sprintf('%s is not exported from %s.', $name, self::CONSTANTS_PATH));
            $found[$name] = $matches[1] + 0;
        }

        $this->assertEquals(
            self::expectedNumbers(),
            $found,
            sprintf('The stage plot limits have drifted. Update %s and %s together.', self::CONSTANTS_PATH, TechRiderStagePlot::class),
        );
    }

    /**
     * The editor's rotation range has to be the server's, or the slider offers an angle that saves
     * and then fails validation.
     */
    public function test_the_editor_rotation_range_matches_the_constraint(): void
    {
        $source = $this->read();

        preg_match('/export const MIN_ROTATION = (-?\d+)/', $source, $min);
        preg_match('/export const MAX_ROTATION = (-?\d+)/', $source, $max);
        self::assertNotEmpty($min, sprintf('No MIN_ROTATION export found in %s.', self::CONSTANTS_PATH));
        self::assertNotEmpty($max, sprintf('No MAX_ROTATION export found in %s.', self::CONSTANTS_PATH));

        $this->assertSame(TechRiderStagePlot::MIN_ROTATION, (int) $min[1]);
        $this->assertSame(TechRiderStagePlot::MAX_ROTATION, (int) $max[1]);
    }

    /**
     * The four quarter turns are shortcut buttons rather than the whole domain now, so they no longer
     * have to equal the constraint. They do still have to be inside it: a shortcut that saves and
     * then fails validation is the same bug as before, just wearing a different hat.
     */
    public function test_every_rotation_shortcut_is_within_the_accepted_range(): void
    {
        preg_match('/export const ROTATIONS = Object\.freeze\(\[([^\]]+)]\)/', $this->read(), $matches);
        self::assertNotEmpty($matches, sprintf('No ROTATIONS export found in %s.', self::CONSTANTS_PATH));

        $rotations = array_map('intval', array_map('trim', explode(',', $matches[1])));
        self::assertNotEmpty($rotations);

        foreach ($rotations as $rotation) {
            $this->assertGreaterThanOrEqual(TechRiderStagePlot::MIN_ROTATION, $rotation);
            $this->assertLessThanOrEqual(TechRiderStagePlot::MAX_ROTATION, $rotation);
        }
    }

    /**
     * The on-canvas grip snaps to this step, so it has to divide a quarter turn exactly. At a step of
     * 20 a snapped drag could never land on 90, and the plot the editor makes easiest to build would
     * be one nobody wants.
     */
    public function test_the_rotation_snap_step_divides_a_quarter_turn(): void
    {
        preg_match('/export const ROTATION_SNAP_STEP = (\d+)/', $this->read(), $matches);
        self::assertNotEmpty($matches, sprintf('No ROTATION_SNAP_STEP export found in %s.', self::CONSTANTS_PATH));

        $step = (int) $matches[1];
        self::assertGreaterThan(0, $step);
        $this->assertSame(0, 90 % $step, sprintf('A snap step of %d cannot reach a quarter turn.', $step));
    }

    /** The default has to be inside the range the server accepts, or a new plot cannot be saved. */
    public function test_the_default_aspect_ratio_is_within_range(): void
    {
        preg_match('/export const DEFAULT_ASPECT_RATIO = ([0-9.]+)/', $this->read(), $matches);
        self::assertNotEmpty($matches);

        $default = $matches[1] + 0;
        $this->assertGreaterThanOrEqual(TechRiderStagePlot::MIN_ASPECT_RATIO, $default);
        $this->assertLessThanOrEqual(TechRiderStagePlot::MAX_ASPECT_RATIO, $default);
    }

    /** The Plan's light ink is what the PDF prints an element with no colour in. */
    public function test_the_plan_ink_matches_the_printed_ink(): void
    {
        preg_match("/export const PLAN_INK_LIGHT = '(#[0-9a-f]{6})'/", $this->read(), $matches);
        self::assertNotEmpty($matches, sprintf('No PLAN_INK_LIGHT export found in %s.', self::CONSTANTS_PATH));

        $this->assertSame(TechRiderStagePlotPrintLayout::DEFAULT_INK, $matches[1]);
    }

    /**
     * A side the editor stores has to be one the server accepts, and the PDF can place. In the same
     * order too: the PDF tries the sides in the enum's order to place the channels.
     */
    public function test_the_label_sides_match_the_enum(): void
    {
        preg_match('/export const LABEL_SIDES = Object\.freeze\(\[([^\]]+)]\)/', $this->read(), $matches);
        self::assertNotEmpty($matches, sprintf('No LABEL_SIDES export found in %s.', self::CONSTANTS_PATH));

        $sides = array_map(static fn (string $side): string => trim($side, " '\n"), explode(',', $matches[1]));
        $expected = array_map(
            static fn (TechRiderStagePlotLabelSide $side): string => $side->value,
            TechRiderStagePlotLabelSide::cases(),
        );

        $this->assertSame($expected, $sides);
    }

    /** The Plan hangs an element's channels across from its label first, as the PDF does. */
    public function test_the_opposite_sides_match_the_enum(): void
    {
        preg_match('/export const OPPOSITE_SIDES = Object\.freeze\(\{([^}]+)}\)/', $this->read(), $matches);
        self::assertNotEmpty($matches, sprintf('No OPPOSITE_SIDES export found in %s.', self::CONSTANTS_PATH));

        preg_match_all("/(\w+): '(\w+)'/", $matches[1], $pairs, PREG_SET_ORDER);
        $expected = [];
        foreach (TechRiderStagePlotLabelSide::cases() as $side) {
            $expected[$side->value] = $side->opposite()->value;
        }

        $this->assertEquals($expected, array_column($pairs, 2, 1));
    }

    /** A preset outside the server's ranges would be refused the moment it is picked. */
    public function test_every_stage_preset_is_within_range(): void
    {
        preg_match_all('/width: ([0-9.]+), depth: ([0-9.]+) }/', $this->read(), $matches, PREG_SET_ORDER);
        self::assertNotEmpty($matches, 'No STAGE_PRESETS entries were parsed.');

        foreach ($matches as [$preset, $width, $depth]) {
            $ratio = ($width + 0) / ($depth + 0);
            self::assertGreaterThanOrEqual(TechRiderStagePlot::MIN_STAGE_WIDTH, $width + 0, $preset);
            self::assertLessThanOrEqual(TechRiderStagePlot::MAX_STAGE_WIDTH, $width + 0, $preset);
            self::assertGreaterThanOrEqual(TechRiderStagePlot::MIN_ASPECT_RATIO, $ratio, $preset);
            self::assertLessThanOrEqual(TechRiderStagePlot::MAX_ASPECT_RATIO, $ratio, $preset);
        }
    }

    /** A new riser has to save. */
    public function test_the_default_riser_size_is_within_range(): void
    {
        preg_match('/export const DEFAULT_RISER_SIZE = ([0-9.]+)/', $this->read(), $matches);
        self::assertNotEmpty($matches, sprintf('No DEFAULT_RISER_SIZE export found in %s.', self::CONSTANTS_PATH));

        foreach (TechRiderStagePlotIcon::Riser->sizeRanges() as $range) {
            $this->assertGreaterThanOrEqual($range['min'], $matches[1] + 0);
            $this->assertLessThanOrEqual($range['max'], $matches[1] + 0);
        }
    }

    private function read(): string
    {
        // tests/Unit/Validator/BandSpace/TechRider -> project root
        $path = \dirname(__DIR__, 5) . '/' . self::CONSTANTS_PATH;
        self::assertFileExists($path);

        $source = file_get_contents($path);
        self::assertIsString($source);

        return $source;
    }
}
