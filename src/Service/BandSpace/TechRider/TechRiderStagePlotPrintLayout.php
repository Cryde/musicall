<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderColour;
use App\Enum\BandSpace\TechRiderStagePlotIcon;
use App\Enum\BandSpace\TechRiderStagePlotLabelSide;
use App\Enum\BandSpace\TechRiderStagePlotPicture;
use App\Validator\BandSpace\TechRider\TechRiderStagePlot;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Lays a stage plot out on the printed page, at real scale and in millimetres (#1463). The public
 * constants mirror stagePlot.js, pinned by TechRiderStagePlotLimitsTest, so the label sides the
 * editor stores hold on paper. Its words are in the translator's locale, which the renderer sets to
 * the rider's language.
 *
 * @phpstan-type PrintedElement array{
 *     icon: TechRiderStagePlotIcon,
 *     variant: string|null,
 *     colour: string|null,
 *     footprint: array{width: float, depth: float},
 *     rotation: int,
 *     frame: TechRiderStagePlotPrintBox,
 *     label: string|null,
 *     label_side: TechRiderStagePlotLabelSide,
 *     channels: string|null,
 * }
 * @phpstan-type GroupLabel array{label: string, label_side: TechRiderStagePlotLabelSide}
 */
readonly class TechRiderStagePlotPrintLayout
{
    /** A4's 210 mm less the renderer's two 14 mm side margins. */
    public const float MAX_WIDTH_MM = 182.0;

    /** Leaves room on the page for the title, the scale and the legend: a deep stage is narrowed. */
    public const float MAX_HEIGHT_MM = 200.0;

    public const float LABEL_FONT_SIZE_MM = 2.1;
    public const float LABEL_GAP_MM = 0.8;

    /** A character's average advance, in ems, and the line height: a label is measured as estimateLabelSize() does. */
    public const float LABEL_CHARACTER_EM = 0.6;
    public const float LABEL_LINE_HEIGHT = 1.25;

    /** The box around an element's channels: its padding left and right, and its border. */
    private const float CHANNELS_PADDING_MM = 0.6;
    private const float CHANNELS_BORDER_MM = 0.2;

    /** The « Face public » bar across the bottom, which the labels and the channels are kept off. */
    public const float FRONT_BAR_MM = 5.0;

    /** The light Plan's ink, for an element with no colour of its own. */
    public const string DEFAULT_INK = '#23272e';

    /** A resizable element is drawn from its picture's nine slices, so its outline is drawn as a border this wide. */
    public const float RESIZABLE_OUTLINE_METRES = 0.006;

    /** The scale bar takes the longest of these that fits SCALE_BAR_MAX_MM, or the shortest. */
    private const array SCALE_BAR_METRES = [10.0, 5.0, 2.0, 1.0, 0.5];
    private const float SCALE_BAR_MAX_MM = 40.0;

    public function __construct(
        private TechRiderStagePlotArtwork $artwork,
        private TranslatorInterface $translator,
        private TechRiderStagePlotStacking $stacking,
    ) {
    }

    /**
     * @param array<array-key, mixed>        $document           the plot as stored, validated on the way in
     * @param string                         $workspace          the export's own directory, deleted once it is printed
     * @param array<string, list<list<int>>> $channelsByElement  each element's input channels by its id, a group per patch list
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

        $groupLabels = self::groupLabels($document['groups'] ?? null);

        $printedElements = [];
        /** @var array<string, non-empty-list<TechRiderStagePlotPrintBox>> $groupFrames each labelled group's members' frames */
        $groupFrames = [];
        foreach (is_array($document['elements'] ?? null) ? $document['elements'] : [] as $element) {
            $icon = is_array($element) ? $this->icon($element['icon'] ?? null) : null;
            if (!is_array($element) || $icon === null) {
                continue;
            }

            $channelGroups = is_string($element['id'] ?? null) ? ($channelsByElement[$element['id']] ?? []) : [];
            $printedElement = $this->printedElement($element, $icon, $width, $height, $stageWidth, $millimetresPerMetre, $channelGroups);

            // A group's label stands for its members': theirs are kept in the plot, not printed.
            $group = is_string($element['group'] ?? null) ? $element['group'] : null;
            if ($group !== null && isset($groupLabels[$group])) {
                $printedElement['label'] = null;
                $groupFrames[$group][] = $printedElement['frame'];
            }
            $printedElements[] = $printedElement;
        }

        $printedGroupLabels = [];
        foreach ($groupFrames as $group => $frames) {
            ['label' => $label, 'label_side' => $side] = $groupLabels[$group];
            $printedGroupLabels[] = ['label' => $label, 'label_side' => $side, 'frame' => TechRiderStagePlotPrintBox::around($frames)];
        }

        // Every label keeps the side the editor stored, so the channels are placed around all of them,
        // and around every footprint but a floor element's (a riser, a rug), which they may sit on. An
        // element's own footprint never takes a side from it: its channels hang past it by the gap.
        $taken = [];
        foreach ($printedElements as $printedElement) {
            if (!$printedElement['icon']->isFloor()) {
                $taken[] = $printedElement['frame'];
            }
            if ($printedElement['label'] !== null) {
                $taken[] = self::textBox($printedElement['frame'], $printedElement['label_side'], trim($printedElement['label']));
            }
        }
        foreach ($printedGroupLabels as $groupLabel) {
            $taken[] = self::textBox($groupLabel['frame'], $groupLabel['label_side'], trim($groupLabel['label']));
        }

        $elements = [];
        foreach ($printedElements as $printedElement) {
            ['frame' => $frame, 'label_side' => $labelSide, 'channels' => $channelsText] = $printedElement;
            $channelsSide = $labelSide->opposite();
            if ($channelsText !== null) {
                [$channelsSide, $channelsBox] = self::placeChannels($frame, $channelsSide, $channelsText, $taken, $width, $height - self::FRONT_BAR_MM);
                $taken[] = $channelsBox;
            }

            $elements[] = $this->element($printedElement, $channelsSide, $millimetresPerMetre, $workspace, $uploads);
        }

        // A floor element under everything, and what stands on something over it, as the Plan draws them.
        $levels = $this->stacking->levels(array_map(fn (array $printedElement): array => [
            'x' => $printedElement['frame']->centreX,
            'y' => $printedElement['frame']->centreY,
            'width' => $printedElement['footprint']['width'] * $millimetresPerMetre,
            'depth' => $printedElement['footprint']['depth'] * $millimetresPerMetre,
            'rotation' => $printedElement['rotation'],
            'floor' => $printedElement['icon']->isFloor(),
            'carries' => $this->artwork->topHeight($printedElement['icon'], $printedElement['variant']) !== null,
        ], $printedElements));
        uksort($elements, static fn (int $a, int $b): int => $levels[$a] <=> $levels[$b]);
        $elements = array_values($elements);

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
                'label' => is_string($entry['label'] ?? null) && $entry['label'] !== '' ? $entry['label'] : $icon->trans($this->translator),
            ];
        }

        return [
            'view' => [
                'width' => round($width, 3),
                'height' => round($height, 3),
                'stage_size' => $this->translator->trans('band_space.tech_rider.pdf.stage_size', [
                    'width' => self::metres($stageWidth),
                    'depth' => self::metres($stageWidth / $aspectRatio),
                ]),
                'audience' => $this->translator->trans('band_space.tech_rider.pdf.audience'),
                'scale_bar' => $this->scaleBar($millimetresPerMetre),
                'label_font_size' => self::LABEL_FONT_SIZE_MM,
                'label_line_height' => self::LABEL_LINE_HEIGHT,
                'channels_padding' => self::CHANNELS_PADDING_MM,
                'channels_border' => self::CHANNELS_BORDER_MM,
                'front_bar_height' => self::FRONT_BAR_MM,
                'elements' => $elements,
                'group_labels' => array_map(static function (array $groupLabel): array {
                    [$left, $top] = $groupLabel['frame']->anchor($groupLabel['label_side'], self::LABEL_GAP_MM);

                    return [
                        'label' => $groupLabel['label'],
                        'label_side' => $groupLabel['label_side']->value,
                        'label_left' => round($left, 3),
                        'label_top' => round($top, 3),
                    ];
                }, $printedGroupLabels),
                'legend' => $legend,
            ],
            'assets' => array_values($uploads),
        ];
    }

    /**
     * The element groups that have a label (#1536), by id, with the side the editor stored for it.
     *
     * @return array<string, GroupLabel>
     */
    private static function groupLabels(mixed $groups): array
    {
        $labels = [];
        foreach (is_array($groups) ? $groups : [] as $group) {
            if (!is_array($group) || !is_string($group['id'] ?? null) || !is_string($group['label'] ?? null) || trim($group['label']) === '') {
                continue;
            }

            $labels[$group['id']] = [
                'label' => $group['label'],
                'label_side' => self::labelSide($group['label_side'] ?? null),
            ];
        }

        return $labels;
    }

    /** The side a label prints on, below when none is stored. */
    private static function labelSide(mixed $side): TechRiderStagePlotLabelSide
    {
        return TechRiderStagePlotLabelSide::tryFrom(is_string($side) ? $side : '') ?? TechRiderStagePlotLabelSide::Below;
    }

    /**
     * What the page needs of an element before anything is printed: where it stands, and what it
     * prints beside it.
     *
     * @param array<array-key, mixed> $element
     * @param list<list<int>>         $channelGroups
     *
     * @return PrintedElement
     */
    private function printedElement(
        array $element,
        TechRiderStagePlotIcon $icon,
        float $width,
        float $height,
        float $stageWidth,
        float $millimetresPerMetre,
        array $channelGroups,
    ): array {
        $variant = $icon->variantOf($element['variant'] ?? null);
        $footprint = $this->footprint($element, $icon, $variant, $stageWidth);
        $rotation = is_int($element['rotation'] ?? null) ? $element['rotation'] : 0;
        $label = is_string($element['label'] ?? null) && $element['label'] !== '' ? $element['label'] : null;

        return [
            'icon' => $icon,
            'variant' => $variant,
            'colour' => $this->colourHex($element['colour'] ?? null),
            'footprint' => $footprint,
            'rotation' => $rotation,
            'frame' => TechRiderStagePlotPrintBox::turned(
                (float) ($element['x'] ?? 0) * $width,
                (float) ($element['y'] ?? 0) * $height,
                $footprint['width'] * $millimetresPerMetre,
                $footprint['depth'] * $millimetresPerMetre,
                $rotation,
            ),
            'label' => $label,
            'label_side' => self::labelSide($element['label_side'] ?? null),
            'channels' => self::channelGroups($channelGroups),
        ];
    }

    /**
     * @param PrintedElement        $printedElement
     * @param array<string, string> $uploads
     *
     * @return array<string, mixed>
     */
    private function element(
        array $printedElement,
        TechRiderStagePlotLabelSide $channelsSide,
        float $millimetresPerMetre,
        string $workspace,
        array &$uploads,
    ): array {
        ['icon' => $icon, 'variant' => $variant, 'footprint' => $footprint, 'frame' => $frame] = $printedElement;
        $isResizable = $icon->isResizable();
        $picture = $isResizable ? $this->resizedPicture($icon, $footprint) : $this->artwork->pictureSize($icon, $variant);
        $colour = $printedElement['colour'];
        [$labelLeft, $labelTop] = $frame->anchor($printedElement['label_side'], self::LABEL_GAP_MM);
        [$channelsLeft, $channelsTop] = $frame->anchor($channelsSide, self::LABEL_GAP_MM);
        $ink = $colour ?? self::DEFAULT_INK;

        return [
            'icon' => $icon->value,
            'image' => $isResizable ? $this->resizedFill($icon, $footprint, $workspace, $uploads) : $this->fill($icon, $uploads, $variant),
            'left' => round($frame->centreX, 3),
            'top' => round($frame->centreY, 3),
            'width' => round($footprint['width'] * $millimetresPerMetre, 3),
            'height' => round($footprint['depth'] * $millimetresPerMetre, 3),
            'rotation' => $printedElement['rotation'],
            'picture_width' => round($picture['width'] * $millimetresPerMetre, 3),
            'picture_height' => round($picture['depth'] * $millimetresPerMetre, 3),
            // A resizable element is outlined by a border in its ink, so it has no ink picture to print.
            'outline' => $isResizable ? round(self::RESIZABLE_OUTLINE_METRES * $millimetresPerMetre, 3) : null,
            'ink' => $ink,
            'ink_image' => $isResizable ? null : $this->ink($icon, $ink, $uploads, $variant),
            'label' => $printedElement['label'],
            'label_colour' => $colour,
            'label_side' => $printedElement['label_side']->value,
            'label_left' => round($labelLeft, 3),
            'label_top' => round($labelTop, 3),
            'channels' => $printedElement['channels'],
            'channels_side' => $channelsSide->value,
            'channels_left' => round($channelsLeft, 3),
            'channels_top' => round($channelsTop, 3),
        ];
    }

    /**
     * The first side whose box stays on the stage and covers nothing taken (a footprint, a label or a
     * channel box), the preferred one first and then LABEL_SIDES order, which the enum's cases follow.
     * With none free, the preferred one. placeChannels() in stagePlotLabels.js places the Plan's the same way.
     *
     * @param list<TechRiderStagePlotPrintBox> $taken
     *
     * @return array{TechRiderStagePlotLabelSide, TechRiderStagePlotPrintBox}
     */
    private static function placeChannels(
        TechRiderStagePlotPrintBox $frame,
        TechRiderStagePlotLabelSide $preferred,
        string $channels,
        array $taken,
        float $width,
        float $height,
    ): array {
        $sides = [$preferred, ...array_filter(
            TechRiderStagePlotLabelSide::cases(),
            static fn (TechRiderStagePlotLabelSide $side): bool => $side !== $preferred,
        )];

        foreach ($sides as $side) {
            $box = self::textBox($frame, $side, $channels, self::CHANNELS_PADDING_MM, self::CHANNELS_BORDER_MM);
            if ($box->isWithin($width, $height) && !array_any($taken, static fn (TechRiderStagePlotPrintBox $other): bool => $box->overlaps($other))) {
                return [$side, $box];
            }
        }

        return [$preferred, self::textBox($frame, $preferred, $channels, self::CHANNELS_PADDING_MM, self::CHANNELS_BORDER_MM)];
    }

    /** A text's box on that side of the frame, with its padding left and right and its border, as estimateLabelSize() measures it. */
    private static function textBox(
        TechRiderStagePlotPrintBox $frame,
        TechRiderStagePlotLabelSide $side,
        string $text,
        float $padding = 0.0,
        float $border = 0.0,
    ): TechRiderStagePlotPrintBox {
        return $frame->beside(
            $side,
            self::textWidth($text) + 2 * ($padding + $border),
            self::LABEL_FONT_SIZE_MM * self::LABEL_LINE_HEIGHT + 2 * $border,
            self::LABEL_GAP_MM,
        );
    }

    /** Measured on an estimate rather than the printed font, as estimateLabelSize() measures. */
    private static function textWidth(string $text): float
    {
        return mb_strlen($text) * self::LABEL_FONT_SIZE_MM * self::LABEL_CHARACTER_EM;
    }

    /**
     * Each patch list's channels in the order the lists print, « 1-8 / 1-6 », or null for none.
     *
     * @param list<list<int>> $groups
     */
    private static function channelGroups(array $groups): ?string
    {
        return $groups === [] ? null : implode(' / ', array_map(self::channelRanges(...), $groups));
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
     * Every model has the size it was built at, except on the sides the plot sizes. A side not sized
     * yet is its model's, but for a riser saved before #1463 with only `scale`, which reads as the
     * square the editor drew it as then. storedSize() in stagePlotScale.js reads them the same way.
     *
     * @param array<array-key, mixed> $element
     *
     * @return array{width: float, depth: float}
     */
    private function footprint(array $element, TechRiderStagePlotIcon $icon, ?string $variant, float $stageWidth): array
    {
        $model = $this->artwork->footprint($icon, $variant);
        $scale = is_numeric($element['scale'] ?? null) ? (float) $element['scale'] : 1.0;

        $footprint = $model;
        foreach ($icon->sizeRanges() as $side => $range) {
            $unsized = $icon === TechRiderStagePlotIcon::Riser
                ? TechRiderStagePlot::LEGACY_RISER_PERCENT / 100 * $scale * $stageWidth
                : $model[$side];
            $footprint[$side] = is_numeric($element[$side] ?? null) ? (float) $element[$side] : self::sizeWithin($unsized, $range);
        }

        return $footprint;
    }

    /**
     * Stepped and clamped as sizeWithin() in stagePlotScale.js, so the PDF prints the size the Plan draws.
     *
     * @param array{min: float, max: float} $range
     */
    private static function sizeWithin(float $metres, array $range): float
    {
        $stepped = round($metres / TechRiderStagePlot::SIZE_STEP) * TechRiderStagePlot::SIZE_STEP;

        return round(min($range['max'], max($range['min'], $stepped)), 1);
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
        $margin = $this->artwork->shadowMargin($icon);

        return [
            'width' => $footprint['width'] + 2 * $margin['width'],
            'depth' => $footprint['depth'] + 2 * $margin['depth'],
        ];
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
            'label' => $this->translator->trans('band_space.tech_rider.pdf.scale_bar', ['metres' => $metres]),
        ];
    }

    /**
     * Gotenberg serves an upload under its basename, the model's name, which no ink or resized name can take.
     *
     * @param array<string, string> $uploads
     */
    private function fill(TechRiderStagePlotIcon $icon, array &$uploads, ?string $variant = null): string
    {
        $file = $this->artwork->pictureFile($icon, TechRiderStagePlotPicture::LightFill, $variant);
        $uploads[basename($file)] = $file;

        return basename($file);
    }

    /**
     * Written once however many elements print it.
     *
     * @param array<string, string> $uploads
     */
    private function ink(TechRiderStagePlotIcon $icon, string $hex, array &$uploads, ?string $variant = null): string
    {
        $name = $this->artwork->inkFileName($icon, $hex, $variant);
        $uploads[$name] ??= $this->artwork->inkFile($icon, $hex, $variant);

        return $name;
    }

    /**
     * @param array{width: float, depth: float} $footprint
     * @param array<string, string> $uploads
     */
    private function resizedFill(TechRiderStagePlotIcon $icon, array $footprint, string $workspace, array &$uploads): string
    {
        $name = $this->artwork->resizedFileName($icon, $footprint['width'], $footprint['depth']);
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

    /** To the centimetre, as the Plan writes them: the message formats it in the document's language, 8,4 or 8.4. */
    private static function metres(float $value): float
    {
        return round($value, 2);
    }
}
