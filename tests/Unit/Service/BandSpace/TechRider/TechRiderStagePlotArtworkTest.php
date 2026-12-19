<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotPicture;
use App\Service\BandSpace\TechRider\TechRiderStagePlotArtwork;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The printed plot draws each ink as a picture tinted here, laid over the fill in the same box: a
 * tinted ink that lost the mask's shape or size would print beside or around its picture. It draws
 * each resizable element as a picture put together here too, at that element's size.
 */
class TechRiderStagePlotArtworkTest extends TestCase
{
    /** Every this many pixels, both ways: the pictures are megapixels and the tint is per pixel. */
    private const int SAMPLE_STEP = 7;

    private string $cacheDir;

    /** Stands for the export's own directory, which the renderer deletes once it has printed. */
    private string $workspace;

    protected function setUp(): void
    {
        $root = sys_get_temp_dir() . '/stage_plot_artwork_test_' . bin2hex(random_bytes(4));
        $this->cacheDir = $root . '/cache';
        $this->workspace = $root . '/workspace';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\dirname($this->cacheDir));
    }

    public function test_the_ink_takes_the_colour_and_keeps_the_mask_shape(): void
    {
        $artwork = $this->artwork();
        $mask = $this->load($artwork->pictureFile(TechRiderStagePlotIcon::GuitarAmp, TechRiderStagePlotPicture::InkMask));
        $ink = $this->load($artwork->inkFile(TechRiderStagePlotIcon::GuitarAmp, '#dc2626'));

        self::assertSame([imagesx($mask), imagesy($mask)], [imagesx($ink), imagesy($ink)]);

        $drawn = 0;
        $wrong = [];
        for ($x = 0; $x < imagesx($mask); $x += self::SAMPLE_STEP) {
            for ($y = 0; $y < imagesy($mask); $y += self::SAMPLE_STEP) {
                $maskPixel = imagecolorsforindex($mask, (int) imagecolorat($mask, $x, $y));
                $inkPixel = imagecolorsforindex($ink, (int) imagecolorat($ink, $x, $y));
                if ($inkPixel['alpha'] !== $maskPixel['alpha']) {
                    $wrong[] = sprintf('alpha at %d,%d', $x, $y);
                }
                // GD's alpha runs from 0, opaque, to 127, transparent.
                if ($maskPixel['alpha'] < 127) {
                    ++$drawn;
                    if ([$inkPixel['red'], $inkPixel['green'], $inkPixel['blue']] !== [0xDC, 0x26, 0x26]) {
                        $wrong[] = sprintf('colour at %d,%d', $x, $y);
                    }
                }
            }
        }

        // Guards against a blank mask, which would pass every check above.
        self::assertGreaterThan(100, $drawn);
        self::assertSame([], array_slice($wrong, 0, 10));
    }

    public function test_the_ink_is_named_by_icon_and_colour_under_the_cache_directory(): void
    {
        $path = $this->artwork()->inkFile(TechRiderStagePlotIcon::DrumKit, '#16A34A');

        self::assertSame($this->cacheDir . '/stage_plot_ink/drum_kit-ink-16a34a.png', $path);
        self::assertSame('drum_kit-ink-16a34a.png', TechRiderStagePlotArtwork::inkFileName(TechRiderStagePlotIcon::DrumKit, '#16A34A'));
    }

    /** Written once: every later render reuses the file rather than tinting the mask again. */
    public function test_an_ink_already_written_is_reused(): void
    {
        $path = $this->artwork()->inkFile(TechRiderStagePlotIcon::BassAmp, '#23272e');
        file_put_contents($path, 'already written');

        self::assertSame($path, $this->artwork()->inkFile(TechRiderStagePlotIcon::BassAmp, '#23272e'));
        self::assertSame('already written', file_get_contents($path));
        self::assertSame([$path], glob(\dirname($path) . '/*'), 'No partial file is left behind');
    }

    /** The 965 px picture of a 1 m riser at 530 px a metre: 217 whole pixels of shadow on each side. */
    public function test_a_riser_keeps_its_shadow_at_its_size_around_any_footprint(): void
    {
        $artwork = $this->artwork();
        $riser = $this->load($artwork->resizedFile(TechRiderStagePlotIcon::Riser, 3, 2, $this->workspace));

        self::assertSame([217 + 1590 + 217, 217 + 1060 + 217], [imagesx($riser), imagesy($riser)]);
        self::assertEqualsWithDelta(['width' => 0.409, 'depth' => 0.409], $artwork->sliceMargin(TechRiderStagePlotIcon::Riser), 0.001);
        // Its surface, opaque, and the far corner of its shadow, clear.
        self::assertSame(['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0], imagecolorsforindex($riser, (int) imagecolorat($riser, 1012, 747)));
        self::assertSame(127, imagecolorsforindex($riser, (int) imagecolorat($riser, 0, 0))['alpha']);
    }

    /**
     * A backdrop widens between its stands: 322 pixels of shadow and its 0.06 m T foot at each end are
     * drawn as they were rendered, so a 2 m backdrop is its 3 m picture with only the banner shortened.
     */
    public function test_a_backdrop_keeps_its_stands_at_their_size_around_any_width(): void
    {
        $artwork = $this->artwork();
        $source = $this->load($artwork->pictureFile(TechRiderStagePlotIcon::Backdrop, TechRiderStagePlotPicture::LightFill));
        $backdrop = $this->load($artwork->resizedFile(TechRiderStagePlotIcon::Backdrop, 2, 0.7, $this->workspace));

        self::assertSame([353 + 996 + 353, 1015], [imagesx($backdrop), imagesy($backdrop)]);
        self::assertEqualsWithDelta(['width' => 0.666, 'depth' => 0.608], $artwork->sliceMargin(TechRiderStagePlotIcon::Backdrop), 0.001);
        // Through the middle of each T foot, 338 pixels in from its end of the picture.
        $alphas = static fn (\GdImage $picture, int $column): array => array_map(
            static fn (int $row): int => imagecolorsforindex($picture, (int) imagecolorat($picture, $column, $row))['alpha'],
            range(0, imagesy($picture) - 1),
        );
        self::assertSame($alphas($source, 338), $alphas($backdrop, 338));
        self::assertSame($alphas($source, imagesx($source) - 339), $alphas($backdrop, imagesx($backdrop) - 339));
        self::assertContains(0, $alphas($backdrop, 338), 'The foot is drawn there');
    }

    /**
     * Across the seam between two slices the shadow fades as smoothly as on either side of it. A row
     * drawn twice, the reason the riser is put together here, would show as a jump.
     */
    public function test_a_riser_has_no_seam_through_its_shadow(): void
    {
        $riser = $this->load($this->artwork()->resizedFile(TechRiderStagePlotIcon::Riser, 3, 2, $this->workspace));
        $column = 150;

        $alphas = array_map(
            static fn (int $row): int => imagecolorsforindex($riser, (int) imagecolorat($riser, $column, $row))['alpha'],
            range(210, 224),
        );
        $steps = array_map(
            static fn (int $above, int $below): int => abs($above - $below),
            array_slice($alphas, 0, -1),
            array_slice($alphas, 1),
        );

        self::assertLessThanOrEqual(1, max($steps), implode(', ', $alphas));
    }

    /** A 12 m riser at the pictures' density would be 46 megapixels: it is drawn smaller instead. */
    public function test_a_large_riser_is_drawn_at_most_2400_pixels_a_side(): void
    {
        $riser = $this->load($this->artwork()->resizedFile(TechRiderStagePlotIcon::Riser, 12, 6, $this->workspace));

        self::assertSame(2400, imagesx($riser));
        self::assertLessThan(1300, imagesy($riser));
    }

    /**
     * Any size a client sends makes a picture of its own, so it goes in the export's directory, deleted
     * with it, never in the cache, where nothing would ever delete it.
     */
    public function test_a_resized_picture_is_written_in_the_export_directory_named_by_its_size(): void
    {
        $path = $this->artwork()->resizedFile(TechRiderStagePlotIcon::Riser, 2.4, 1.2, $this->workspace);

        self::assertSame($this->workspace . '/riser-240x120.png', $path);
        self::assertDirectoryDoesNotExist($this->cacheDir);
        self::assertSame('riser-121x121.png', TechRiderStagePlotArtwork::resizedFileName(TechRiderStagePlotIcon::Riser, 1.2096, 1.2096));
    }

    /**
     * The table, the rack and the amps with a level top carry what stands on them (#1526), at the
     * height their model measures. The acoustic amp leans back, so nothing stands on it.
     */
    public function test_a_table_a_rack_and_the_amps_carry_at_their_top(): void
    {
        $artwork = $this->artwork();
        $tops = [];
        foreach (TechRiderStagePlotIcon::cases() as $icon) {
            $top = $artwork->topHeight($icon);
            if ($top !== null) {
                $tops[$icon->value] = $top;
            }
        }

        self::assertSame([
            'guitar_amp' => 1.07,
            'guitar_stack' => 1.81,
            'guitar_combo' => 0.534,
            'guitar_combo_small' => 0.452,
            'bass_amp' => 1.38,
            'bass_combo' => 0.655,
            'bass_cab' => 0.65,
            'keyboard_amp' => 0.615,
            'io_rack' => 0.71,
            'table' => 0.75,
        ], $tops);
    }

    private function artwork(): TechRiderStagePlotArtwork
    {
        // tests/Unit/Service/BandSpace/TechRider -> project root
        return new TechRiderStagePlotArtwork(\dirname(__DIR__, 5), $this->cacheDir);
    }

    /** The shipped pictures are WebP, the ones GD writes per export PNG. */
    private function load(string $path): \GdImage
    {
        $image = imagecreatefromstring((string) file_get_contents($path));
        self::assertInstanceOf(\GdImage::class, $image);

        return $image;
    }
}
