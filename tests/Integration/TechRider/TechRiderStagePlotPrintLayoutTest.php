<?php declare(strict_types=1);

namespace App\Tests\Integration\TechRider;

use App\Service\BandSpace\TechRider\TechRiderStagePlotPrintLayout;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The channels an element prints beside it on the PDF (#1466): how they read, and on which side.
 */
class TechRiderStagePlotPrintLayoutTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{list<int>, string|null}>
     */
    public static function channelTextProvider(): iterable
    {
        yield 'a run' => [[1, 2, 3, 4, 5, 6, 7, 8], '1-8'];
        yield 'a run and a gap' => [[1, 2, 3, 4, 5, 6, 7, 8, 12], '1-8, 12'];
        yield 'unsorted, with a channel twice' => [[9, 3, 1, 2, 2], '1-3, 9'];
        yield 'one channel' => [[17], '17'];
        yield 'none' => [[], null];
    }

    /**
     * @param list<int> $channels
     */
    #[DataProvider('channelTextProvider')]
    public function test_the_channels_read_as_ranges(array $channels, ?string $expected): void
    {
        $element = $this->layOut(['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5], ['kit' => $channels]);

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

    /** The stored side was measured for the label alone, so the channels take the other one. */
    #[DataProvider('sideProvider')]
    public function test_the_channels_sit_opposite_the_label(?string $labelSide, string $expected): void
    {
        $element = ['id' => 'kit', 'icon' => 'drum_kit', 'x' => 0.5, 'y' => 0.5, 'label' => 'Batterie'];
        if ($labelSide !== null) {
            $element['label_side'] = $labelSide;
        }

        $laidOut = $this->layOut($element, ['kit' => [1, 2]]);

        $this->assertSame($expected, $laidOut['channels_side']);
        $this->assertSame(
            [$laidOut['label_left'], $laidOut['label_top']],
            $this->mirrored($laidOut['channels_left'], $laidOut['channels_top'], $laidOut['left'], $laidOut['top']),
        );
    }

    /**
     * @param array<string, mixed>     $element
     * @param array<string, list<int>> $channels
     *
     * @return array<string, mixed>
     */
    private function layOut(array $element, array $channels): array
    {
        $layout = self::getContainer()->get(TechRiderStagePlotPrintLayout::class);
        $result = $layout->layout(
            ['version' => 1, 'stage' => ['aspect_ratio' => 1.4, 'width' => 10], 'elements' => [$element]],
            sys_get_temp_dir(),
            $channels,
        );

        /** @var array<string, mixed> $laidOut */
        $laidOut = $result['view']['elements'][0];

        return $laidOut;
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
