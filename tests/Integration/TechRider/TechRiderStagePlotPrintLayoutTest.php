<?php declare(strict_types=1);

namespace App\Tests\Integration\TechRider;

use App\Service\BandSpace\TechRider\TechRiderStagePlotPrintLayout;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The channels an element prints beside it on the PDF (#1466): how they read, and on which side,
 * clear of the labels, the stage's edge and the « Face public » bar (#1488), and of every picture
 * but a floor element's (#1492).
 */
class TechRiderStagePlotPrintLayoutTest extends KernelTestCase
{
    /**
     * One group per patch list giving the element input rows, in the order the lists print (#1486).
     *
     * @return iterable<string, array{list<list<int>>, string|null}>
     */
    public static function channelTextProvider(): iterable
    {
        yield 'a run' => [[[1, 2, 3, 4, 5, 6, 7, 8]], '1-8'];
        yield 'a run and a gap' => [[[1, 2, 3, 4, 5, 6, 7, 8, 12]], '1-8, 12'];
        yield 'unsorted, with a channel twice' => [[[9, 3, 1, 2, 2]], '1-3, 9'];
        yield 'one channel' => [[[17]], '17'];
        yield 'two lists, each read on its own' => [[[1, 2, 3, 4, 5, 6, 7, 8], [1, 2, 3, 4, 5, 6]], '1-8 / 1-6'];
        yield 'two lists, in the order given' => [[[4, 5], [1, 2, 3, 12]], '4-5 / 1-3, 12'];
        yield 'none' => [[], null];
    }

    /**
     * @param list<list<int>> $channelGroups
     */
    #[DataProvider('channelTextProvider')]
    public function test_the_channels_read_as_ranges(array $channelGroups, ?string $expected): void
    {
        $element = $this->layOut(['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5], ['kit' => $channelGroups]);

        $this->assertSame($expected, $element['channels']);
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function sideProvider(): iterable
    {
        yield 'label below' => ['below', 'above'];
        yield 'label above' => ['above', 'below'];
        yield 'label left' => ['left', 'right'];
        yield 'label right' => ['right', 'left'];
        yield 'no side stored, so below' => [null, 'above'];
    }

    /** With room all around, the channels take the side opposite the label. */
    #[DataProvider('sideProvider')]
    public function test_the_channels_sit_opposite_the_label(?string $labelSide, string $expected): void
    {
        $element = ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie'];
        if ($labelSide !== null) {
            $element['label_side'] = $labelSide;
        }

        $laidOut = $this->layOut($element, ['kit' => [[1, 2]]]);

        $this->assertSame($expected, $laidOut['channels_side']);
        $this->assertSame(
            [$laidOut['label_left'], $laidOut['label_top']],
            $this->mirrored($laidOut['channels_left'], $laidOut['channels_top'], $laidOut['left'], $laidOut['top']),
        );
    }

    /**
     * A DI just upstage of an amp hangs its label where the amp's channels would go, above the amp.
     * The amp's own label is below, so they go right.
     */
    public function test_the_channels_keep_off_a_neighbours_label(): void
    {
        [$amp] = $this->layOutPlot([
            ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.5, 'y' => 0.5, 'label' => 'Ampli', 'label_side' => 'below'],
            ['id' => 'di', 'icon' => 'di_box', 'x' => 0.5, 'y' => 0.42, 'label' => 'DI', 'label_side' => 'below'],
        ], ['amp' => [[1, 2]]]);

        $this->assertSame(['side' => 'right', 'left' => 98.716, 'top' => 65.0], $this->channelsPlacement($amp));
    }

    /** Against the left edge, the left side would be clipped: below is the first free one after it. */
    public function test_the_channels_keep_on_the_stage(): void
    {
        [$amp] = $this->layOutPlot([
            ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.03, 'y' => 0.5, 'label' => 'Ampli', 'label_side' => 'right'],
        ], ['amp' => [[1, 2]]]);

        $this->assertSame(['side' => 'below', 'left' => 5.46, 'top' => 69.167], $this->channelsPlacement($amp));
    }

    /** Below the amp is still on the stage but under the « Face public » bar, which is painted over it. */
    public function test_the_channels_keep_off_the_front_bar(): void
    {
        [$amp] = $this->layOutPlot([
            ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.5, 'y' => 0.93, 'label' => 'Ampli', 'label_side' => 'above'],
        ], ['amp' => [[1, 2]]]);

        $this->assertSame(['side' => 'right', 'left' => 98.716, 'top' => 120.9], $this->channelsPlacement($amp));
    }

    /** The amp's channels are placed first, above it, where the DI's would go below the DI. */
    public function test_the_channels_keep_off_a_channel_box_already_placed(): void
    {
        [, $di] = $this->layOutPlot([
            ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.5, 'y' => 0.5, 'label' => 'Ampli', 'label_side' => 'below'],
            ['id' => 'di', 'icon' => 'di_box', 'x' => 0.5, 'y' => 0.414, 'label' => 'DI', 'label_side' => 'above'],
        ], ['amp' => [[1, 2]], 'di' => [[3]]]);

        $this->assertSame(['side' => 'right', 'left' => 92.71, 'top' => 53.82], $this->channelsPlacement($di));
    }

    /** A wedge just upstage of an amp with no label covers where the amp's channels would go, above it. */
    public function test_the_channels_keep_off_a_neighbours_footprint(): void
    {
        [$amp] = $this->layOutPlot([
            ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.5, 'y' => 0.5],
            ['id' => 'wedge', 'icon' => 'wedge_monitor', 'x' => 0.5, 'y' => 0.418],
        ], ['amp' => [[1, 2]]]);

        $this->assertSame(['side' => 'below', 'left' => 91.0, 'top' => 69.167], $this->channelsPlacement($amp));
    }

    /** A drum rug lies under everything, so the amp's channels may print on it, above the amp. */
    public function test_the_channels_may_sit_on_a_floor_element(): void
    {
        [, $amp] = $this->layOutPlot([
            ['id' => 'rug', 'icon' => 'drum_rug', 'x' => 0.5, 'y' => 0.34],
            ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.5, 'y' => 0.5],
        ], ['amp' => [[1, 2]]]);

        $this->assertSame(['side' => 'above', 'left' => 91.0, 'top' => 60.833], $this->channelsPlacement($amp));
    }

    /** A kit wider and deeper than a 2 m stage has no free side at all, so its channels stay opposite the label. */
    public function test_the_channels_stay_opposite_the_label_when_no_side_is_free(): void
    {
        [$kit] = $this->layOutPlot([
            ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie', 'label_side' => 'below'],
        ], ['kit' => [[1, 2, 3, 4, 5, 6, 7, 8]]], stageWidth: 2);

        $this->assertSame(['side' => 'above', 'left' => 91.0, 'top' => -17.7], $this->channelsPlacement($kit));
    }

    /** A laptop put on the plot before the table it stands on prints over the table, and the table over the riser (#1526). */
    public function test_what_stands_on_something_prints_over_it_whatever_order_it_was_placed_in(): void
    {
        $laidOut = $this->layOutPlot([
            ['id' => 'laptop', 'icon' => 'laptop_alone', 'x' => 0.5, 'y' => 0.5],
            ['id' => 'table', 'icon' => 'table', 'x' => 0.51, 'y' => 0.5],
            ['id' => 'riser', 'icon' => 'riser', 'x' => 0.5, 'y' => 0.5, 'width' => 3, 'depth' => 2],
        ], []);

        $this->assertSame(['riser', 'table', 'laptop_alone'], array_column($laidOut, 'icon'));
    }

    /** A kit is bigger than the table its centre is over, so it stands beside it and keeps its place. */
    public function test_an_element_bigger_than_the_table_under_it_keeps_its_place(): void
    {
        $laidOut = $this->layOutPlot([
            ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5],
            ['id' => 'table', 'icon' => 'table', 'x' => 0.5, 'y' => 0.5],
        ], []);

        $this->assertSame(['drum_kit', 'table'], array_column($laidOut, 'icon'));
    }

    /**
     * A kick drum prints the version it was placed in, its own picture, ink and size (#1528), and one
     * it does not come in as its default model. At 10 m wide a metre is 18.2 mm.
     */
    public function test_a_kick_drum_prints_the_version_it_was_placed_in(): void
    {
        $laidOut = $this->layOutPlot([
            ['id' => 'double', 'icon' => 'kick_drum', 'x' => 0.3, 'y' => 0.5, 'variant' => 'double_pedal_two_toms'],
            ['id' => 'single', 'icon' => 'kick_drum', 'x' => 0.5, 'y' => 0.5],
            ['id' => 'unknown', 'icon' => 'kick_drum', 'x' => 0.7, 'y' => 0.5, 'variant' => 'three_toms'],
        ], []);

        $this->assertSame([
            ['kick_drum.double_pedal_two_toms.webp', 'kick_drum.double_pedal_two_toms-ink-23272e.png', 14.797, 15.907, 33.27, 34.38],
            ['kick_drum.webp', 'kick_drum-ink-23272e.png', 12.431, 15.907, 27.373, 30.867],
            ['kick_drum.webp', 'kick_drum-ink-23272e.png', 12.431, 15.907, 27.373, 30.867],
        ], array_map(
            static fn (array $element): array => [
                $element['image'],
                $element['ink_image'],
                $element['width'],
                $element['height'],
                $element['picture_width'],
                $element['picture_height'],
            ],
            $laidOut,
        ));
    }

    /**
     * A group's label (#1536) is printed once, below the box around its members, on the side the
     * editor stored, and its members' own labels are not printed while it has one. At 10 m wide a
     * metre is 18.2 mm: the box runs from 65.884 to 79.716 mm across, the amp's width, and down to
     * the pedalboard's front edge at 83.333 mm, 0.586 m deep around 78 mm.
     */
    public function test_a_group_label_is_printed_once_around_its_members(): void
    {
        $result = $this->layOutDocument([
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 10],
            'elements' => [
                ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.4, 'y' => 0.5, 'label' => 'Ampli', 'group' => 'g1'],
                ['id' => 'board', 'icon' => 'pedalboard', 'x' => 0.4, 'y' => 0.6, 'label' => 'Pédalier', 'group' => 'g1'],
                ['id' => 'mic', 'icon' => 'vocal_mic', 'x' => 0.7, 'y' => 0.6, 'label' => 'Chant'],
            ],
            'groups' => [['id' => 'g1', 'label' => 'Guitare 1', 'label_side' => 'below']],
        ]);

        $this->assertEquals(['guitar_amp' => null, 'pedalboard' => null, 'vocal_mic' => 'Chant'], array_column($result['elements'], 'label', 'icon'));
        $this->assertSame([
            ['label' => 'Guitare 1', 'label_side' => 'below', 'label_left' => 72.8, 'label_top' => 84.133],
        ], $result['group_labels']);
    }

    /** A group with no label prints nothing of its own: each member keeps its label. */
    public function test_the_members_of_a_group_without_a_label_keep_theirs(): void
    {
        $result = $this->layOutDocument([
            'version' => 1,
            'stage' => ['aspect_ratio' => 1.4, 'width' => 10],
            'elements' => [
                ['id' => 'amp', 'icon' => 'guitar_amp', 'x' => 0.4, 'y' => 0.5, 'label' => 'Ampli', 'group' => 'g1'],
                ['id' => 'board', 'icon' => 'pedalboard', 'x' => 0.4, 'y' => 0.6, 'label' => 'Pédalier', 'group' => 'g1'],
            ],
            'groups' => [['id' => 'g1', 'label' => null]],
        ]);

        $this->assertSame(['Ampli', 'Pédalier'], array_column($result['elements'], 'label'));
        $this->assertSame([], $result['group_labels']);
    }

    /**
     * @return iterable<string, array{string, list<string>, string, string, string}>
     */
    public static function documentLanguageProvider(): iterable
    {
        yield 'French' => ['fr', ['Grosse caisse', 'Retours'], 'Scène de 4,2 × 3 m (largeur × profondeur)', '0,5 m', 'Face public'];
        yield 'English' => ['en', ['Kick drum', 'Retours'], 'Stage 4.2 × 3 m (width × depth)', '0.5 m', 'Audience'];
    }

    /**
     * The renderer sets the translator to the rider's language (#1498): a legend entry without a label
     * prints the catalogue's name in it, the stage and the scale their sizes with that language's decimal
     * mark, and a label the band wrote stays as written.
     *
     * @param list<string> $legend
     */
    #[DataProvider('documentLanguageProvider')]
    public function test_the_plot_prints_in_the_language_of_the_document(string $locale, array $legend, string $stageSize, string $scale, string $audience): void
    {
        $layout = self::getContainer()->get(TechRiderStagePlotPrintLayout::class);

        $result = self::getContainer()->get(LocaleSwitcher::class)->runWithLocale($locale, static fn (): array => $layout->layout(
            [
                'version' => 1,
                'stage' => ['aspect_ratio' => 1.4, 'width' => 4.2],
                'legend' => [['icon' => 'kick_drum', 'label' => ''], ['icon' => 'wedge_monitor', 'label' => 'Retours']],
            ],
            sys_get_temp_dir(),
            [],
        ));

        $this->assertSame($legend, array_column($result['view']['legend'], 'label'));
        $this->assertSame($stageSize, $result['view']['stage_size']);
        $this->assertSame($scale, $result['view']['scale_bar']['label']);
        $this->assertSame($audience, $result['view']['audience']);
    }

    /**
     * @param array<string, mixed> $document
     *
     * @return array<string, mixed> the page's view
     */
    private function layOutDocument(array $document): array
    {
        $layout = self::getContainer()->get(TechRiderStagePlotPrintLayout::class);

        return $layout->layout($document, sys_get_temp_dir(), [])['view'];
    }

    /**
     * @param array<string, mixed>           $element
     * @param array<string, list<list<int>>> $channels
     *
     * @return array<string, mixed>
     */
    private function layOut(array $element, array $channels): array
    {
        return $this->layOutPlot([$element], $channels)[0];
    }

    /**
     * The stage prints 182 by 130 mm, the « Face public » bar over its last 5 mm, and at 10 m wide
     * a metre is 18.2 mm.
     *
     * @param list<array<string, mixed>>     $elements
     * @param array<string, list<list<int>>> $channels
     *
     * @return list<array<string, mixed>>
     */
    private function layOutPlot(array $elements, array $channels, float $stageWidth = 10): array
    {
        $layout = self::getContainer()->get(TechRiderStagePlotPrintLayout::class);
        $result = $layout->layout(
            ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => $stageWidth], 'elements' => $elements],
            sys_get_temp_dir(),
            $channels,
        );

        /** @var list<array<string, mixed>> $laidOut */
        $laidOut = $result['view']['elements'];

        return $laidOut;
    }

    /**
     * @param array<string, mixed> $laidOut
     *
     * @return array{side: mixed, left: mixed, top: mixed}
     */
    private function channelsPlacement(array $laidOut): array
    {
        return ['side' => $laidOut['channels_side'], 'left' => $laidOut['channels_left'], 'top' => $laidOut['channels_top']];
    }

    /**
     * The point on the other side of the element's centre: an unturned element's box is symmetric,
     * so the label and the channels lie at the same distance either side of it.
     *
     * @return array{float, float}
     */
    private function mirrored(float $left, float $top, float $centreLeft, float $centreTop): array
    {
        return [round(2 * $centreLeft - $left, 3), round(2 * $centreTop - $top, 3)];
    }
}
