<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotPicture;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * What `npm run stage-plot-artwork` rendered for each icon (#1462), in metres: its real footprint and
 * the height of a top that carries (#1526), read from the manifest, and the size of its plan pictures,
 * which are centred on the footprint and wider than it by their shadow. Also the pictures only the
 * printed plot needs, made with GD. A variant (#1528) has its own, under its model's name.
 *
 * Read once per process: the files only change with a deploy.
 *
 * @phpstan-type Manifest array{pixels_per_metre: int|float, footprints: array<string, array{width: int|float, depth: int|float, top?: int|float, ends?: array{width?: int|float, depth?: int|float}}>}
 */
class TechRiderStagePlotArtwork
{
    private const string MANIFEST_FILE = 'manifest.json';

    /** Under the cache directory, so a deploy starts afresh with the pictures it ships. */
    private const string INK_DIRECTORY = 'stage_plot_ink';

    /** A 12 m riser at the pictures' density would be 46 megapixels; this still prints finer than 300 dpi. */
    private const int MAX_RESIZED_PIXELS = 2400;

    /** @var Manifest|null */
    private ?array $manifest = null;

    /** @var array<string, array{int, int}> */
    private array $pixelSizes = [];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDir,
    ) {
    }

    /** @return array{width: float, depth: float} */
    public function footprint(TechRiderStagePlotIcon $icon, ?string $variant = null): array
    {
        $model = $icon->modelName($variant);
        $footprint = $this->manifest()['footprints'][$model]
            ?? throw new \RuntimeException(sprintf('The stage plot manifest has no footprint for %s.', $model));

        return ['width' => (float) $footprint['width'], 'depth' => (float) $footprint['depth']];
    }

    /** How high what stands on the icon's top stands, or null when nothing stands on it. */
    public function topHeight(TechRiderStagePlotIcon $icon, ?string $variant = null): ?float
    {
        $top = $this->manifest()['footprints'][$icon->modelName($variant)]['top'] ?? null;

        return $top === null ? null : (float) $top;
    }

    /**
     * The plan pictures of one icon all share this size, which the artwork test pins.
     *
     * @return array{width: float, depth: float}
     */
    public function pictureSize(TechRiderStagePlotIcon $icon, ?string $variant = null): array
    {
        [$width, $depth] = $this->pixelSize($icon, $variant);

        return [
            'width' => round($width / $this->pixelsPerMetre(), 3),
            'depth' => round($depth / $this->pixelsPerMetre(), 3),
        ];
    }

    /**
     * A resizable picture's border that keeps its size however wide or deep the element, in metres:
     * its shadow, and the ends of its model that are not stretched (a backdrop's stands).
     *
     * @return array{width: float, depth: float}
     */
    public function sliceMargin(TechRiderStagePlotIcon $icon): array
    {
        [$sliceX, $sliceY] = $this->slices($icon);

        return ['width' => $sliceX / $this->pixelsPerMetre(), 'depth' => $sliceY / $this->pixelsPerMetre()];
    }

    /**
     * A resizable picture's margin around its footprint, in metres: its shadow, to the whole pixel
     * resizedFile() puts it together at.
     *
     * @return array{width: float, depth: float}
     */
    public function shadowMargin(TechRiderStagePlotIcon $icon): array
    {
        $slice = $this->sliceMargin($icon);
        $ends = $this->ends($icon);

        return ['width' => $slice['width'] - $ends['width'], 'depth' => $slice['depth'] - $ends['depth']];
    }

    public function pictureFile(TechRiderStagePlotIcon $icon, TechRiderStagePlotPicture $picture, ?string $variant = null): string
    {
        return $this->projectDir . '/public' . $icon->picturePath($picture, $variant);
    }

    /**
     * The icon's ink mask tinted in one colour, written once: a CSS mask does not print (see the
     * README beside the pictures).
     *
     * @param string $hex `#rrggbb`
     */
    public function inkFile(TechRiderStagePlotIcon $icon, string $hex, ?string $variant = null): string
    {
        $path = sprintf('%s/%s/%s', $this->cacheDir, self::INK_DIRECTORY, self::inkFileName($icon, $hex, $variant));
        if (is_file($path)) {
            return $path;
        }

        $image = $this->load($icon, TechRiderStagePlotPicture::InkMask, $variant);

        // The mask is black wherever it is drawn, so adding the colour gives the colour, alpha kept.
        [$red, $green, $blue] = sscanf($hex, '#%02x%02x%02x') ?? [0, 0, 0];
        if (!imagefilter($image, IMG_FILTER_COLORIZE, (int) $red, (int) $green, (int) $blue)) {
            // Written anyway, the mask would be cached and print black for good.
            throw new \RuntimeException(sprintf('The ink of %s cannot be tinted %s.', $icon->modelName($variant), $hex));
        }

        return $this->write($image, $path);
    }

    /** Gotenberg serves an upload under its basename, so the name carries both the model and the colour. */
    public static function inkFileName(TechRiderStagePlotIcon $icon, string $hex, ?string $variant = null): string
    {
        return sprintf('%s-ink-%s.png', $icon->modelName($variant), strtolower(ltrim($hex, '#')));
    }

    /**
     * A resizable icon's light fill at one size, its nine slices put together into one picture,
     * written into the export's own directory: printed apart, the slices show their seams (see the
     * README beside the pictures).
     */
    public function resizedFile(TechRiderStagePlotIcon $icon, float $width, float $depth, string $directory): string
    {
        $source = $this->load($icon, TechRiderStagePlotPicture::LightFill);
        [$sliceX, $sliceY] = $this->slices($icon);
        $sourceColumns = [0, $sliceX, imagesx($source) - $sliceX, imagesx($source)];
        $sourceRows = [0, $sliceY, imagesy($source) - $sliceY, imagesy($source)];

        $ends = $this->ends($icon);
        $centreWidth = ($width - 2 * $ends['width']) * $this->pixelsPerMetre();
        $centreDepth = ($depth - 2 * $ends['depth']) * $this->pixelsPerMetre();
        $scale = min(1.0, self::MAX_RESIZED_PIXELS / max(2 * $sliceX + $centreWidth, 2 * $sliceY + $centreDepth));
        $columns = self::sliceEdges($sliceX, $centreWidth, $scale);
        $rows = self::sliceEdges($sliceY, $centreDepth, $scale);

        $image = imagecreatetruecolor($columns[3], $rows[3]);
        if ($image === false) {
            throw new \RuntimeException(sprintf('No picture of %d by %d pixels can be made.', $columns[3], $rows[3]));
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        foreach ([0, 1, 2] as $column) {
            foreach ([0, 1, 2] as $row) {
                imagecopyresampled(
                    $image,
                    $source,
                    $columns[$column],
                    $rows[$row],
                    $sourceColumns[$column],
                    $sourceRows[$row],
                    $columns[$column + 1] - $columns[$column],
                    $rows[$row + 1] - $rows[$row],
                    $sourceColumns[$column + 1] - $sourceColumns[$column],
                    $sourceRows[$row + 1] - $sourceRows[$row],
                );
            }
        }

        return $this->write($image, sprintf('%s/%s', $directory, self::resizedFileName($icon, $width, $depth)));
    }

    /** Named to the centimetre, finer than the editor's step and than any printer. */
    public static function resizedFileName(TechRiderStagePlotIcon $icon, float $width, float $depth): string
    {
        return sprintf('%s-%dx%d.png', $icon->value, (int) round($width * 100), (int) round($depth * 100));
    }

    /**
     * A resizable picture's border kept at its size, in whole pixels, so no row of it is drawn twice.
     *
     * @return array{int, int}
     */
    private function slices(TechRiderStagePlotIcon $icon): array
    {
        [$width, $depth] = $this->pixelSize($icon);
        $model = $this->footprint($icon);
        $ends = $this->ends($icon);

        return [
            (int) floor(($width - ($model['width'] - 2 * $ends['width']) * $this->pixelsPerMetre()) / 2),
            (int) floor(($depth - ($model['depth'] - 2 * $ends['depth']) * $this->pixelsPerMetre()) / 2),
        ];
    }

    /**
     * How far in from each edge a resizable model keeps its size, in metres: what stands at its ends,
     * which stretching would widen with the element.
     *
     * @return array{width: float, depth: float}
     */
    private function ends(TechRiderStagePlotIcon $icon): array
    {
        $ends = $this->manifest()['footprints'][$icon->value]['ends'] ?? [];

        return ['width' => (float) ($ends['width'] ?? 0), 'depth' => (float) ($ends['depth'] ?? 0)];
    }

    /**
     * Where the three slices along one side start and end in the resized picture.
     *
     * @return array{0, int<0, max>, int<1, max>, int<1, max>}
     */
    private static function sliceEdges(int $slice, float $centre, float $scale): array
    {
        $edge = max(0, (int) round($slice * $scale));
        // From the whole side, so rounding never takes it past MAX_RESIZED_PIXELS.
        $middle = max(1, (int) round((2 * $slice + $centre) * $scale) - 2 * $edge);

        return [0, $edge, $edge + $middle, 2 * $edge + $middle];
    }

    /**
     * Read once per icon: the catalogue asks for every size and slice on each request.
     *
     * @return array{int, int}
     */
    private function pixelSize(TechRiderStagePlotIcon $icon, ?string $variant = null): array
    {
        $model = $icon->modelName($variant);
        if (!isset($this->pixelSizes[$model])) {
            $size = getimagesize($this->pictureFile($icon, TechRiderStagePlotPicture::LightFill, $variant));
            if ($size === false) {
                throw new \RuntimeException(sprintf('The plan picture of %s is not readable.', $model));
            }
            $this->pixelSizes[$model] = [$size[0], $size[1]];
        }

        return $this->pixelSizes[$model];
    }

    private function load(TechRiderStagePlotIcon $icon, TechRiderStagePlotPicture $picture, ?string $variant = null): \GdImage
    {
        $image = imagecreatefromwebp($this->pictureFile($icon, $picture, $variant));
        if ($image === false) {
            throw new \RuntimeException(sprintf('The %s picture of %s is not readable.', $picture->value, $icon->modelName($variant)));
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private function write(\GdImage $image, string $path): string
    {
        ob_start();
        $written = imagepng($image);
        $png = (string) ob_get_clean();
        if (!$written) {
            throw new \RuntimeException(sprintf('The picture %s cannot be encoded.', $path));
        }

        // dumpFile() writes aside and renames, so a render running alongside never uploads half a file.
        (new Filesystem())->dumpFile($path, $png);

        return $path;
    }

    private function pixelsPerMetre(): float
    {
        return (float) $this->manifest()['pixels_per_metre'];
    }

    /** @return Manifest */
    private function manifest(): array
    {
        if ($this->manifest === null) {
            $path = sprintf('%s/public/%s/%s', $this->projectDir, TechRiderStagePlotIcon::IMAGE_DIRECTORY, self::MANIFEST_FILE);
            $json = file_get_contents($path);
            if ($json === false) {
                throw new \RuntimeException(sprintf('The stage plot manifest %s is not readable.', $path));
            }

            /** @var Manifest $manifest committed output of the artwork script, which the artwork test checks */
            $manifest = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            $this->manifest = $manifest;
        }

        return $this->manifest;
    }
}
