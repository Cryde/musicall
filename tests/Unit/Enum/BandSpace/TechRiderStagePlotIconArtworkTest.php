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
    public function test_every_icon_has_its_rendered_pictures(): void
    {
        $missing = [];
        foreach (TechRiderStagePlotIcon::cases() as $icon) {
            foreach (TechRiderStagePlotPicture::cases() as $picture) {
                $path = $this->publicPath($icon->picturePath($picture));
                $size = is_file($path) ? getimagesize($path) : false;
                $type = $picture->extension() === 'png' ? IMAGETYPE_PNG : IMAGETYPE_WEBP;
                if ($size === false || $size[2] !== $type) {
                    $missing[] = $icon->picturePath($picture);
                }
            }
        }

        self::assertSame([], $missing, 'These pictures are missing or not in their format. Add the model to its family in assets/js/stagePlot/families/ and run npm run stage-plot-artwork.');
    }

    /**
     * The PDF tints the ink and puts the riser's slices together with GD, which reads a grey PNG with
     * an alpha as truecolour: a palette picture would take the tint as a new palette entry.
     */
    public function test_gd_reads_the_printed_pictures_as_truecolour_with_alpha(): void
    {
        $notTruecolour = [];
        foreach ([TechRiderStagePlotIcon::Riser, TechRiderStagePlotIcon::GuitarAmp, TechRiderStagePlotIcon::Harp] as $icon) {
            foreach ([TechRiderStagePlotPicture::LightFill, TechRiderStagePlotPicture::InkMask] as $picture) {
                $image = imagecreatefrompng($this->publicPath($icon->picturePath($picture)));
                if ($image === false || !imageistruecolor($image) || imagecolorsforindex($image, (int) imagecolorat($image, 0, 0))['alpha'] !== 127) {
                    $notTruecolour[] = $icon->picturePath($picture);
                }
            }
        }

        self::assertSame([], $notTruecolour, 'These pictures are not truecolour with a transparent corner.');
    }

    /** Chrome tags every WebP with its colour profile, which the artwork script drops: 92 KiB of the 5 MiB budget. */
    public function test_no_webp_picture_carries_a_colour_profile(): void
    {
        $tagged = [];
        foreach (TechRiderStagePlotIcon::cases() as $icon) {
            foreach ([TechRiderStagePlotPicture::DarkFill, TechRiderStagePlotPicture::Thumbnail] as $picture) {
                $webp = file_get_contents($this->publicPath($icon->picturePath($picture)));
                self::assertIsString($webp);
                if (in_array('ICCP', $this->webpChunkTypes($webp), true)) {
                    $tagged[] = $icon->picturePath($picture);
                }
            }
        }

        self::assertSame([], $tagged, 'These pictures carry an ICC profile. Run npm run stage-plot-artwork.');
    }

    /** The other direction: a picture with no case is rendered from a model nothing can place. */
    public function test_every_rendered_picture_has_an_icon(): void
    {
        $slugs = TechRiderStagePlotIcon::values();
        $orphans = [];
        foreach (TechRiderStagePlotPicture::cases() as $picture) {
            $files = glob(sprintf('%s/%s/*', $this->imageDirectory(), $picture->value));
            self::assertIsArray($files);
            // Guards against the glob matching nothing, which would make this pass vacuously.
            self::assertNotEmpty($files, sprintf('%s holds no picture.', $picture->value));

            foreach ($files as $file) {
                // A picture left in its former format is an orphan too: nothing serves it any more.
                $expected = sprintf('%s.%s', pathinfo($file, PATHINFO_FILENAME), $picture->extension());
                if (!in_array(pathinfo($file, PATHINFO_FILENAME), $slugs, true) || basename($file) !== $expected) {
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
        foreach (TechRiderStagePlotIcon::cases() as $icon) {
            [$width, $depth] = $this->pixelSize($icon, TechRiderStagePlotPicture::LightFill);
            [$inkWidth, $inkDepth] = $this->pixelSize($icon, TechRiderStagePlotPicture::InkMask);
            [$darkWidth, $darkDepth] = $this->pixelSize($icon, TechRiderStagePlotPicture::DarkFill);
            // Each side of the dark fill is rounded to the pixel on its own, so the shorter side
            // follows the scale of the longer one within a pixel.
            $darkAspectHolds = $width >= $depth
                ? abs($darkDepth - $depth * $darkWidth / $width) <= 1
                : abs($darkWidth - $width * $darkDepth / $depth) <= 1;
            // Fewer pixels, never more: the dark fill is only drawn on screens.
            $darkFits = $darkWidth > 0 && $darkWidth <= $width && $darkDepth > 0 && $darkDepth <= $depth;
            if ([$inkWidth, $inkDepth] !== [$width, $depth] || !$darkAspectHolds || !$darkFits) {
                $mismatched[] = sprintf('%s (%dx%d, ink %dx%d, dark %dx%d)', $icon->value, $width, $depth, $inkWidth, $inkDepth, $darkWidth, $darkDepth);
            }
        }

        self::assertSame([], $mismatched, 'These icons have plan pictures that do not share one box.');
    }

    /** The manifest gives each picture its real size: an icon missing from it cannot be drawn to scale. */
    public function test_the_manifest_has_an_entry_for_every_icon_and_an_icon_for_every_entry(): void
    {
        $json = file_get_contents($this->imageDirectory() . '/manifest.json');
        self::assertIsString($json);
        $manifest = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['footprints']);

        $slugs = TechRiderStagePlotIcon::values();
        $entries = array_keys($manifest['footprints']);
        self::assertSame([], array_values(array_diff($slugs, $entries)), 'These icons have no manifest entry. Run npm run stage-plot-artwork.');
        self::assertSame([], array_values(array_diff($entries, $slugs)), 'These manifest entries have no matching TechRiderStagePlotIcon case.');
    }

    public function test_a_picture_url_names_its_directory_the_icon_and_its_format(): void
    {
        self::assertSame(
            '/images/band_space/stage_plot/plan/ink/drum_kit.png',
            TechRiderStagePlotIcon::DrumKit->picturePath(TechRiderStagePlotPicture::InkMask),
        );
        self::assertSame(
            '/images/band_space/stage_plot/thumb/drum_kit.webp',
            TechRiderStagePlotIcon::DrumKit->picturePath(TechRiderStagePlotPicture::Thumbnail),
        );
    }

    public function test_every_icon_has_a_distinct_label(): void
    {
        $labels = array_map(
            static fn (TechRiderStagePlotIcon $icon): string => $icon->label(),
            TechRiderStagePlotIcon::cases(),
        );

        // Two icons sharing a label are indistinguishable in the picker's list.
        self::assertSame(array_unique($labels), $labels);
    }

    /** @return array{int, int} */
    private function pixelSize(TechRiderStagePlotIcon $icon, TechRiderStagePlotPicture $picture): array
    {
        $size = getimagesize($this->publicPath($icon->picturePath($picture)));
        self::assertIsArray($size, sprintf('%s is not readable.', $icon->picturePath($picture)));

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
