<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotLabelSide;
use App\Service\BandSpace\TechRider\TechRiderStagePlotPrintBox;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PDF measures its channel boxes as the editor measures its labels: the cases of labelBox() in
 * stagePlotLabels.test.js, with the same numbers.
 */
class TechRiderStagePlotPrintBoxTest extends TestCase
{
    /**
     * @return iterable<string, array{TechRiderStagePlotLabelSide, array{float, float, float, float}}>
     */
    public static function sideProvider(): iterable
    {
        yield 'below, centred on the element' => [TechRiderStagePlotLabelSide::Below, [40.0, 56.0, 60.0, 61.0]];
        yield 'above' => [TechRiderStagePlotLabelSide::Above, [40.0, 39.0, 60.0, 44.0]];
        yield 'right, centred on its height' => [TechRiderStagePlotLabelSide::Right, [56.0, 47.5, 76.0, 52.5]];
        yield 'left, centred on its height' => [TechRiderStagePlotLabelSide::Left, [24.0, 47.5, 44.0, 52.5]];
    }

    /**
     * @param array{float, float, float, float} $expected left, top, right, bottom
     */
    #[DataProvider('sideProvider')]
    public function test_a_text_hangs_beside_its_element(TechRiderStagePlotLabelSide $side, array $expected): void
    {
        $element = new TechRiderStagePlotPrintBox(50, 50, 5, 5);

        $box = $element->beside($side, 20, 5, 1);

        $this->assertSame($expected, [$box->left(), $box->top(), $box->right(), $box->bottom()]);
    }

    public function test_two_boxes_that_only_touch_do_not_overlap(): void
    {
        $box = new TechRiderStagePlotPrintBox(10, 10, 5, 5);

        $this->assertFalse($box->overlaps(new TechRiderStagePlotPrintBox(20, 10, 5, 5)));
        $this->assertFalse($box->overlaps(new TechRiderStagePlotPrintBox(10, 20, 5, 5)));
        $this->assertTrue($box->overlaps(new TechRiderStagePlotPrintBox(19, 19, 5, 5)));
    }

    public function test_a_box_on_the_edge_of_an_area_is_within_it(): void
    {
        $this->assertTrue((new TechRiderStagePlotPrintBox(5, 5, 5, 5))->isWithin(10, 10));
        $this->assertFalse((new TechRiderStagePlotPrintBox(4.9, 5, 5, 5))->isWithin(10, 10));
        $this->assertFalse((new TechRiderStagePlotPrintBox(5, 5.1, 5, 5))->isWithin(10, 10));
    }
}
