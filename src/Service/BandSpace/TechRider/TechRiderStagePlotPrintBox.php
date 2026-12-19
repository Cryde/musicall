<?php declare(strict_types=1);

namespace App\Service\BandSpace\TechRider;

use App\Enum\BandSpace\TechRiderStagePlotLabelSide;

/**
 * A box on the printed plot, in millimetres: an element's turned footprint, or a label or a channel
 * box hung beside one. The geometry of labelAnchor() and labelBox() in stagePlotLabels.js.
 */
final readonly class TechRiderStagePlotPrintBox
{
    public function __construct(
        public float $centreX,
        public float $centreY,
        public float $halfWidth,
        public float $halfHeight,
    ) {
    }

    /** The bounding box of a footprint turned by that many degrees, as rotatedHalfExtent() in stagePlotScale.js. */
    public static function turned(float $centreX, float $centreY, float $width, float $depth, int $rotation): self
    {
        $radians = deg2rad($rotation);

        return new self(
            $centreX,
            $centreY,
            (abs($width * cos($radians)) + abs($depth * sin($radians))) / 2,
            (abs($width * sin($radians)) + abs($depth * cos($radians))) / 2,
        );
    }

    /**
     * The box around them all: an element group's members (#1536), whose label hangs from it.
     *
     * @param non-empty-list<self> $boxes
     */
    public static function around(array $boxes): self
    {
        $left = min(array_map(static fn (self $box): float => $box->left(), $boxes));
        $right = max(array_map(static fn (self $box): float => $box->right(), $boxes));
        $top = min(array_map(static fn (self $box): float => $box->top(), $boxes));
        $bottom = max(array_map(static fn (self $box): float => $box->bottom(), $boxes));

        return new self(($left + $right) / 2, ($top + $bottom) / 2, ($right - $left) / 2, ($bottom - $top) / 2);
    }

    /**
     * Just past the box on that side, centred on it: where a label hangs from.
     *
     * @return array{float, float}
     */
    public function anchor(TechRiderStagePlotLabelSide $side, float $gap): array
    {
        return match ($side) {
            TechRiderStagePlotLabelSide::Below => [$this->centreX, $this->bottom() + $gap],
            TechRiderStagePlotLabelSide::Above => [$this->centreX, $this->top() - $gap],
            TechRiderStagePlotLabelSide::Right => [$this->right() + $gap, $this->centreY],
            TechRiderStagePlotLabelSide::Left => [$this->left() - $gap, $this->centreY],
        };
    }

    /** The box a text of this size covers on that side, hung from its anchor the way the page's CSS hangs it. */
    public function beside(TechRiderStagePlotLabelSide $side, float $width, float $height, float $gap): self
    {
        [$x, $y] = $this->anchor($side, $gap);
        $halfWidth = $width / 2;
        $halfHeight = $height / 2;

        return match ($side) {
            TechRiderStagePlotLabelSide::Below => new self($x, $y + $halfHeight, $halfWidth, $halfHeight),
            TechRiderStagePlotLabelSide::Above => new self($x, $y - $halfHeight, $halfWidth, $halfHeight),
            TechRiderStagePlotLabelSide::Right => new self($x + $halfWidth, $y, $halfWidth, $halfHeight),
            TechRiderStagePlotLabelSide::Left => new self($x - $halfWidth, $y, $halfWidth, $halfHeight),
        };
    }

    /** Two boxes that only touch do not cover each other. */
    public function overlaps(self $other): bool
    {
        return $this->left() < $other->right()
            && $this->right() > $other->left()
            && $this->top() < $other->bottom()
            && $this->bottom() > $other->top();
    }

    /** Whether it lies wholly in an area of that size, measured from the top left corner. */
    public function isWithin(float $width, float $height): bool
    {
        return $this->left() >= 0 && $this->top() >= 0 && $this->right() <= $width && $this->bottom() <= $height;
    }

    public function left(): float
    {
        return $this->centreX - $this->halfWidth;
    }

    public function right(): float
    {
        return $this->centreX + $this->halfWidth;
    }

    public function top(): float
    {
        return $this->centreY - $this->halfHeight;
    }

    public function bottom(): float
    {
        return $this->centreY + $this->halfHeight;
    }
}
