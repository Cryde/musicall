<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderColour;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotLabelSide;
use App\Enum\BandSpace\TechRiderStagePlotPicture;
use App\Validator\BandSpace\TechRider\TechRiderStagePlot;

/**
 * Lays a stage plot out on the printed page, at real scale and in millimetres (#1463). The public
 * constants mirror stagePlot.js, pinned by TechRiderStagePlotLimitsTest, so the label sides the
 * editor stores hold on paper.
 */
readonly class TechRiderStagePlotPrintLayout
{
    /** A4's 210 mm less the renderer's two 14 mm side margins. */
    public const float MAX_WIDTH_MM = 182.0;

    /** Leaves room on the page for the title, the scale and the legend: a deep stage is narrowed. */
    public const float MAX_HEIGHT_MM = 200.0;

    public const float LABEL_FONT_SIZE_MM = 2.1;
    public const float LABEL_GAP_MM = 0.8;

    /** The « Face public » bar across the bottom, which the editor keeps labels off. */
    public const float FRONT_BAR_MM = 5.0;

    /** The light Plan's ink, for an element with no colour of its own. */
    public const string DEFAULT_INK = '#23272e';

    /** A resizable element is drawn from its picture's nine slices, so its outline is drawn as a border this wide. */
    public const float RISER_OUTLINE_METRES = 0.006;

    /** The scale bar takes the longest of these that fits SCALE_BAR_MAX_MM, or the shortest. */
    private const array SCALE_BAR_METRES = [10.0, 5.0, 2.0, 1.0, 0.5];
    private const float SCALE_BAR_MAX_MM = 40.0;

    public function __construct(private TechRiderStagePlotArtwork $artwork)
    {
    }

    /**
     * @param array<array-key, mixed>   $document           the plot as stored, validated on the way in
     * @param string                    $workspace          the export's own directory, deleted once it is printed
     * @param array<string, list<int>>  $channelsByElement  the input channels the patch list gives each element, by its id
     *
     * @return array{view: array<string, mixed>, assets: list<string>}
     */
    public function layout(array $document, string $workspace, array $channelsByElement): array
    {
        $stage = is_array($document['stage'] ?? null) ? $document['stage'] : [];
        $aspectRatio = is_numeric($stage['aspect_ratio'] ?? null) ? (float) $stage['aspect_ratio'] : TechRiderStagePlot::DEFAULT_ASPECT_RATIO;
        $stageWidth = is_numeric($stage['width'] ?? null) ? (float) $stage['width'] : TechRiderStagePlot::DEFAULT_STAGE_WIDTH;

        $width = min(self::MAX_WIDTH_MM, self::MAX_HEIGHT_MM * $aspectRatio);
        $height = $width / $aspectRatio;
        $millimetresPerMetre = $width / $stageWidth;

        /** @var array<string, string> $uploads every picture the page prints, by the name Gotenberg serves it under */
        $uploads = [];

        $elements = [];
        foreach (is_array($document['elements'] ?? null) ? $document['elements'] : [] as $element) {
            $icon = is_array($element) ? $this->icon($element['icon'] ?? null) : null;
            if (!is_array($element) || $icon === null) {
                continue;
            }

            $channels = is_string($element['id'] ?? null) ? ($channelsByElement[$element['id']] ?? []) : [];
            $elements[] = $this->element($element, $icon, $width, $height, $stageWidth, $millimetresPerMetre, $workspace, $uploads, $channels);
        }

        usort($elements, static fn (array $a, array $b): int => $b['floor'] <=> $a['floor']);

        $legend = [];
        foreach (is_array($document['legend'] ?? null) ? $document['legend'] : [] as $entry) {
            $icon = is_array($entry) ? $this->icon($entry['icon'] ?? null) : null;
            if (!is_array($entry) || $icon === null) {
                continue;
            }

            $legend[] = [
                'icon' => $icon->value,
                'image' => $this->fill($icon, $uploads),
                // The legend has no element behind it, so it takes the ink of an element with no colour.
                'ink_image' => $this->ink($icon, self::DEFAULT_INK, $uploads),
                'label' => is_string($entry['label'] ?? null) && $entry['label'] !== '' ? $entry['label'] : $icon->label(),
            ];
        }

        return [
            'view' => [
                'width' => round($width, 3),
                'height' => round($height, 3),
                'stage_width' => self::metres($stageWidth),
                'stage_depth' => self::metres($stageWidth / $aspectRatio),
                'scale_bar' => $this->scaleBar($millimetresPerMetre),
                'label_font_size' => self::LABEL_FONT_SIZE_MM,
                'front_bar_height' => self::FRONT_BAR_MM,
                'elements' => $elements,
                'legend' => $legend,
            ],
            'assets' => array_values($uploads),
        ];
    }

    /**
     * @param array<array-key, mixed> $element
     * @param array<string, string> $uploads
     * @param list<int>             $channels
     *
     * @return array<string, mixed>
     */
    private function element(
        array $element,
        TechRiderStagePlotIcon $icon,
        float $width,
        float $height,
        float $stageWidth,
        float $millimetresPerMetre,
        string $workspace,
        array &$uploads,
        array $channels,
    ): array {
        $isResizable = $icon->isResizable();
        $footprint = $this->footprint($element, $icon, $stageWidth);
        $picture = $isResizable ? $this->resizedPicture($icon, $footprint) : $this->artwork->pictureSize($icon);
        $rotation = is_int($element['rotation'] ?? null) ? $element['rotation'] : 0;
        $centreX = (float) ($element['x'] ?? 0) * $width;
        $centreY = (float) ($element['y'] ?? 0) * $height;
        $footprintWidth = $footprint['width'] * $millimetresPerMetre;
        $footprintDepth = $footprint['depth'] * $millimetresPerMetre;
        $colour = $this->colourHex($element['colour'] ?? null);
        $label = is_string($element['label'] ?? null) && $element['label'] !== '' ? $element['label'] : null;
        $side = TechRiderStagePlotLabelSide::tryFrom(is_string($element['label_side'] ?? null) ? $element['label_side'] : '')
            ?? TechRiderStagePlotLabelSide::Below;
        [$labelLeft, $labelTop] = $this->labelAnchor($side, $centreX, $centreY, $footprintWidth, $footprintDepth, $rotation);
        // The stored side was measured for the label alone, so the opposite one is free of it.
        $channelsSide = $side->opposite();
        [$channelsLeft, $channelsTop] = $this->labelAnchor($channelsSide, $centreX, $centreY, $footprintWidth, $footprintDepth, $rotation);
        $ink = $colour ?? self::DEFAULT_INK;

        return [
            'icon' => $icon->value,
            'image' => $isResizable ? $this->resizedFill($icon, $footprint, $workspace, $uploads) : $this->fill($icon, $uploads),
            'left' => round($centreX, 3),
            'top' => round($centreY, 3),
            'width' => round($footprintWidth, 3),
            'height' => round($footprintDepth, 3),
            'rotation' => $rotation,
            'picture_width' => round($picture['width'] * $millimetresPerMetre, 3),
            'picture_height' => round($picture['depth'] * $millimetresPerMetre, 3),
            'floor' => $icon->isFloor(),
            // A resizable element is outlined by a border in its ink, so it has no ink picture to print.
            'outline' => $isResizable ? round(self::RISER_OUTLINE_METRES * $millimetresPerMetre, 3) : null,
            'ink' => $ink,
            'ink_image' => $isResizable ? null : $this->ink($icon, $ink, $uploads),
            'label' => $label,
            'label_colour' => $colour,
            'label_side' => $side->value,
            'label_left' => round($labelLeft, 3),
            'label_top' => round($labelTop, 3),
            'channels' => self::channelRanges($channels),
            'channels_side' => $channelsSide->value,
            'channels_left' => round($channelsLeft, 3),
            'channels_top' => round($channelsTop, 3),
        ];
    }

    /**
     * The channels as a console reads them: « 1-8 », or « 1-8, 12 » around a gap. Null for none.
     *
     * @param list<int> $channels
     */
    private static function channelRanges(array $channels): ?string
    {
        $channels = array_values(array_unique($channels));
        sort($channels);

        /** @var list<array{int, int}> $ranges */
        $ranges = [];
        foreach ($channels as $channel) {
            $last = array_key_last($ranges);
            if ($last !== null && $channel === $ranges[$last][1] + 1) {
                $ranges[$last][1] = $channel;
            } else {
                $ranges[] = [$channel, $channel];
            }
        }

        if ($ranges === []) {
            return null;
        }

        return implode(', ', array_map(
            static fn (array $range): string => $range[0] === $range[1] ? (string) $range[0] : $range[0] . '-' . $range[1],
            $ranges,
        ));
    }

    /**
     * Every model has the size it was built at, except a resizable one, which the plot sizes. A riser
     * saved before #1463 has only `scale`, and reads as the square the editor drew it as then.
     *
     * @param array<array-key, mixed> $element
     *
     * @return array{width: float, depth: float}
     */
    private function footprint(array $element, TechRiderStagePlotIcon $icon, float $stageWidth): array
    {
        if (!$icon->isResizable()) {
            return $this->artwork->footprint($icon);
        }

        $scale = is_numeric($element['scale'] ?? null) ? (float) $element['scale'] : 1.0;
        $legacySide = self::riserSide(TechRiderStagePlot::LEGACY_RISER_PERCENT / 100 * $scale * $stageWidth);

        return [
            'width' => is_numeric($element['width'] ?? null) ? (float) $element['width'] : $legacySide,
            'depth' => is_numeric($element['depth'] ?? null) ? (float) $element['depth'] : $legacySide,
        ];
    }

    /** Stepped and clamped as riserSide() in stagePlotScale.js, so the PDF prints the size the Plan draws. */
    private static function riserSide(float $metres): float
    {
        $stepped = round($metres / TechRiderStagePlot::SIZE_STEP) * TechRiderStagePlot::SIZE_STEP;

        return round(min(TechRiderStagePlot::MAX_RISER_SIZE, max(TechRiderStagePlot::MIN_RISER_SIZE, $stepped)), 1);
    }

    /**
     * A resizable picture is its footprint with its shadow around it, at the size it was rendered at.
     *
     * @param array{width: float, depth: float} $footprint
     *
     * @return array{width: float, depth: float}
     */
    private function resizedPicture(TechRiderStagePlotIcon $icon, array $footprint): array
    {
        $margin = $this->artwork->sliceMargin($icon);

        return [
            'width' => $footprint['width'] + 2 * $margin['width'],
            'depth' => $footprint['depth'] + 2 * $margin['depth'],
        ];
    }

    /**
     * Just past the rotated footprint's bounding box on that side. Mirrors labelAnchor() in
     * stagePlotLabels.js, which decided the side against this geometry.
     *
     * @return array{float, float}
     */
    private function labelAnchor(
        TechRiderStagePlotLabelSide $side,
        float $centreX,
        float $centreY,
        float $footprintWidth,
        float $footprintDepth,
        int $rotation,
    ): array {
        $radians = deg2rad($rotation);
        $halfX = (abs($footprintWidth * cos($radians)) + abs($footprintDepth * sin($radians))) / 2;
        $halfY = (abs($footprintWidth * sin($radians)) + abs($footprintDepth * cos($radians))) / 2;

        return match ($side) {
            TechRiderStagePlotLabelSide::Below => [$centreX, $centreY + $halfY + self::LABEL_GAP_MM],
            TechRiderStagePlotLabelSide::Above => [$centreX, $centreY - $halfY - self::LABEL_GAP_MM],
            TechRiderStagePlotLabelSide::Right => [$centreX + $halfX + self::LABEL_GAP_MM, $centreY],
            TechRiderStagePlotLabelSide::Left => [$centreX - $halfX - self::LABEL_GAP_MM, $centreY],
        };
    }

    /** @return array{length: float, label: string} */
    private function scaleBar(float $millimetresPerMetre): array
    {
        $metres = self::SCALE_BAR_METRES[array_key_last(self::SCALE_BAR_METRES)];
        foreach (self::SCALE_BAR_METRES as $candidate) {
            if ($candidate * $millimetresPerMetre <= self::SCALE_BAR_MAX_MM) {
                $metres = $candidate;

                break;
            }
        }

        return [
            'length' => round($metres * $millimetresPerMetre, 3),
            'label' => self::metres($metres) . ' m',
        ];
    }

    /**
     * Gotenberg serves an upload under its basename: `{slug}.png`, which no ink or resized name can take.
     *
     * @param array<string, string> $uploads
     */
    private function fill(TechRiderStagePlotIcon $icon, array &$uploads): string
    {
        $file = $this->artwork->pictureFile($icon, TechRiderStagePlotPicture::LightFill);
        $uploads[basename($file)] = $file;

        return basename($file);
    }

    /**
     * Written once however many elements print it.
     *
     * @param array<string, string> $uploads
     */
    private function ink(TechRiderStagePlotIcon $icon, string $hex, array &$uploads): string
    {
        $name = TechRiderStagePlotArtwork::inkFileName($icon, $hex);
        $uploads[$name] ??= $this->artwork->inkFile($icon, $hex);

        return $name;
    }

    /**
     * @param array{width: float, depth: float} $footprint
     * @param array<string, string> $uploads
     */
    private function resizedFill(TechRiderStagePlotIcon $icon, array $footprint, string $workspace, array &$uploads): string
    {
        $name = TechRiderStagePlotArtwork::resizedFileName($icon, $footprint['width'], $footprint['depth']);
        $uploads[$name] ??= $this->artwork->resizedFile($icon, $footprint['width'], $footprint['depth'], $workspace);

        return $name;
    }

    private function icon(mixed $value): ?TechRiderStagePlotIcon
    {
        return is_string($value) ? TechRiderStagePlotIcon::tryFrom($value) : null;
    }

    private function colourHex(mixed $colour): ?string
    {
        return is_string($colour) ? TechRiderColour::tryFrom($colour)?->hex() : null;
    }

    /** French, to the centimetre, without trailing zeros: 8,4 and 0,5, as the Plan writes them. */
    private static function metres(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }
}
