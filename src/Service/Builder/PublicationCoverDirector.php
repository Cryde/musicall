<?php declare(strict_types=1);

namespace App\Service\Builder;

use App\Entity\Image\PublicationCover;
use Psr\Clock\ClockInterface;

class PublicationCoverDirector
{
    public function __construct(
        private readonly ClockInterface $clock,
    ) {
    }

    public function build(string $path, int $size): PublicationCover
    {
        $cover = new PublicationCover();
        $cover->imageSize = $size;
        $cover->imageName = $path;
        $cover->updatedAt = $this->clock->now();

        return $cover;
    }
}
