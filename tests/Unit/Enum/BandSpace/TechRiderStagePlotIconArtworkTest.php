<?php declare(strict_types=1);

namespace App\Tests\Unit\Enum\BandSpace;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotPicture;
use PHPUnit\Framework\TestCase;

/**
 * An icon is two halves that live apart: a case in the enum and its pictures on disk, rendered from
 * its 3D model. Adding one and forgetting the other produces a picker entry with a broken image, or a
 * file nobody can reach, and neither shows up until somebody looks at the screen.
 *
 * This is the seam, so this is where it is checked.
 */
class TechRiderStagePlotIconArtworkTest extends TestCase
{
    /** A variant is drawn on the Plan only: the catalogue tile stays its entry's (#1528). */
    private const array VARIANT_PICTURES = [
        TechRiderStagePlotPicture::LightFill,
        TechRiderStagePlotPicture::DarkFill,
        TechRiderStagePlotPicture::InkMask,
    ];

    public function test_every_icon_has_its_rendered_pictures(): void
    {
        $missing = [];
        foreach (self::models() as [$icon, $variant, $pictures]) {
            foreach ($pictures as $picture) {
                $path = $this->publicPath($icon->picturePath($picture, $variant));
                $size = is_file($path) ? getimagesize($path) : false;
                if ($size === false || $size[2] !== IMAGETYPE_WEBP) {
                    $missing[] = $icon->picturePath($picture, $variant);
                }
            }
        }

        self::assertSame([], $missing, 'These pictures are missing or not in their format. Add the model to its family in assets/js/stagePlot/families/ and run npm run stage-plot-artwork.');
    }

    /**
     * The PDF tints the ink and puts the riser's slices together with GD, which must read the lossless
     * WebP as truecolour, its transparency kept: the tint works on each pixel's own colour.
     */
    public function test_gd_reads_the_printed_pictures_as_truecolour_with_alpha(): void
    {
        $notTruecolour = [];
        foreach ([TechRiderStagePlotIcon::Riser, TechRiderStagePlotIcon::GuitarAmp, TechRiderStagePlotIcon::Harp] as $icon) {
            foreach ([TechRiderStagePlotPicture::LightFill, TechRiderStagePlotPicture::InkMask] as $picture) {
                $image = imagecreatefromwebp($this->publicPath($icon->picturePath($picture)));
                if ($image === false || !imageistruecolor($image) || imagecolorsforindex($image, (int) imagecolorat($image, 0, 0))['alpha'] !== 127) {
                    $notTruecolour[] = $icon->picturePath($picture);
                }
            }
        }

        self::assertSame([], $notTruecolour, 'These pictures are not truecolour with a transparent corner.');
    }

    /** Chrome tags every WebP with its colour profile, which the artwork script drops: 92 KiB of the 5 MiB budget. */
    public function test_no_picture_carries_a_colour_profile(): void
    {
        $tagged = [];
        foreach (self::models() as [$icon, $variant, $pictures]) {
            foreach ($pictures as $picture) {
                $webp = file_get_contents($this->publicPath($icon->picturePath($picture, $variant)));
                self::assertIsString($webp);
                if (in_array('ICCP', $this->webpChunkTypes($webp), true)) {
                    $tagged[] = $icon->picturePath($picture, $variant);
                }
            }
        }

        self::assertSame([], $tagged, 'These pictures carry an ICC profile. Run npm run stage-plot-artwork.');
    }

    /** The other direction: a picture with no case, or no variant, is rendered from a model nothing can place. */
    public function test_every_rendered_picture_has_an_icon(): void
    {
        $orphans = [];
        foreach (TechRiderStagePlotPicture::cases() as $picture) {
            $names = self::modelNames($picture);
            $files = glob(sprintf('%s/%s/*', $this->imageDirectory(), $picture->value));
            self::assertIsArray($files);
            // Guards against the glob matching nothing, which would make this pass vacuously.
            self::assertNotEmpty($files, sprintf('%s holds no picture.', $picture->value));

            foreach ($files as $file) {
                // A picture left in its former format is an orphan too: nothing serves it any more.
                $expected = sprintf('%s.%s', pathinfo($file, PATHINFO_FILENAME), $picture->extension());
                if (!in_array(pathinfo($file, PATHINFO_FILENAME), $names, true) || basename($file) !== $expected) {
                    $orphans[] = sprintf('%s/%s', $picture->value, basename($file));
                }
            }
        }

        self::assertSame([], $orphans, 'These pictures have no matching TechRiderStagePlotIcon case.');
    }

    /**
     * The Plan and the PDF lay the ink mask over the fill in one box, and TechRiderStagePlotArtwork
     * sizes every plan picture from the light fill: a mask of another size would print beside its
     * picture. The dark fill spans the same box in fewer pixels, so only its proportions must match.
     */
    public function test_the_plan_pictures_of_an_icon_share_one_box(): void
    {
        $mismatched = [];
        foreach (self::models() as [$icon, $variant]) {
            [$width, $depth] = $this->pixelSize($icon, TechRiderStagePlotPicture::LightFill, $variant);
            [$inkWidth, $inkDepth] = $this->pixelSize($icon, TechRiderStagePlotPicture::InkMask, $variant);
            [$darkWidth, $darkDepth] = $this->pixelSize($icon, TechRiderStagePlotPicture::DarkFill, $variant);
            // Each side of the dark fill is rounded to the pixel on its own, so the shorter side
            // follows the scale of the longer one within a pixel.
            $darkAspectHolds = $width >= $depth
                ? abs($darkDepth - $depth * $darkWidth / $width) <= 1
                : abs($darkWidth - $width * $darkDepth / $depth) <= 1;
            // Fewer pixels, never more: the dark fill is only drawn on screens.
            $darkFits = $darkWidth > 0 && $darkWidth <= $width && $darkDepth > 0 && $darkDepth <= $depth;
            if ([$inkWidth, $inkDepth] !== [$width, $depth] || !$darkAspectHolds || !$darkFits) {
                $mismatched[] = sprintf('%s (%dx%d, ink %dx%d, dark %dx%d)', $icon->modelName($variant), $width, $depth, $inkWidth, $inkDepth, $darkWidth, $darkDepth);
            }
        }

        self::assertSame([], $mismatched, 'These icons have plan pictures that do not share one box.');
    }

    /** The manifest gives each picture its real size: an icon or a variant missing from it cannot be drawn to scale. */
    public function test_the_manifest_has_an_entry_for_every_icon_and_an_icon_for_every_entry(): void
    {
        $json = file_get_contents($this->imageDirectory() . '/manifest.json');
        self::assertIsString($json);
        $manifest = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['footprints']);

        $names = self::modelNames(TechRiderStagePlotPicture::LightFill);
        $entries = array_keys($manifest['footprints']);
        self::assertSame([], array_values(array_diff($names, $entries)), 'These icons have no manifest entry. Run npm run stage-plot-artwork.');
        self::assertSame([], array_values(array_diff($entries, $names)), 'These manifest entries have no matching TechRiderStagePlotIcon case.');
    }

    public function test_a_picture_url_names_its_directory_the_icon_and_its_format(): void
    {
        self::assertSame(
            '/images/band_space/stage_plot/plan/ink/drum_kit.webp',
            TechRiderStagePlotIcon::DrumKit->picturePath(TechRiderStagePlotPicture::InkMask),
        );
        self::assertSame(
            '/images/band_space/stage_plot/thumb/drum_kit.webp',
            TechRiderStagePlotIcon::DrumKit->picturePath(TechRiderStagePlotPicture::Thumbnail),
        );
        self::assertSame(
            '/images/band_space/stage_plot/plan/light/kick_drum.double_pedal_two_toms.webp',
            TechRiderStagePlotIcon::KickDrum->picturePath(TechRiderStagePlotPicture::LightFill, 'double_pedal_two_toms'),
        );
    }

    /**
     * Every model there are pictures of: each icon's default model with all its pictures, then each of
     * its variants with its Plan pictures.
     *
     * @return iterable<array{TechRiderStagePlotIcon, ?string, list<TechRiderStagePlotPicture>}>
     */
    private static function models(): iterable
    {
        foreach (TechRiderStagePlotIcon::cases() as $icon) {
            yield [$icon, null, TechRiderStagePlotPicture::cases()];
            foreach ($icon->variants() as $variant) {
                yield [$icon, $variant, self::VARIANT_PICTURES];
            }
        }
    }

    /**
     * The names the models of one kind of picture are filed under.
     *
     * @return list<string>
     */
    private static function modelNames(TechRiderStagePlotPicture $picture): array
    {
        $names = [];
        foreach (self::models() as [$icon, $variant, $pictures]) {
            if (in_array($picture, $pictures, true)) {
                $names[] = $icon->modelName($variant);
            }
        }

        return $names;
    }

    /** @return array{int, int} */
    private function pixelSize(TechRiderStagePlotIcon $icon, TechRiderStagePlotPicture $picture, ?string $variant = null): array
    {
        $size = getimagesize($this->publicPath($icon->picturePath($picture, $variant)));
        self::assertIsArray($size, sprintf('%s is not readable.', $icon->picturePath($picture, $variant)));

        return [$size[0], $size[1]];
    }

    /**
     * A WebP is a RIFF file: a 12-byte header, then chunks of a type, a size and a payload padded to
     * an even length.
     *
     * @return list<string>
     */
    private function webpChunkTypes(string $webp): array
    {
        $types = [];
        $offset = 12;
        while ($offset + 8 <= \strlen($webp)) {
            $types[] = substr($webp, $offset, 4);
            $size = unpack('V', $webp, $offset + 4)[1];
            $offset += 8 + $size + $size % 2;
        }

        return $types;
    }

    private function imageDirectory(): string
    {
        return $this->projectPath('public/' . TechRiderStagePlotIcon::IMAGE_DIRECTORY);
    }

    private function publicPath(string $picturePath): string
    {
        return $this->projectPath('public' . $picturePath);
    }

    private function projectPath(string $relativePath): string
    {
        // tests/Unit/Enum/BandSpace -> project root
        return \dirname(__DIR__, 4) . '/' . $relativePath;
    }
}
