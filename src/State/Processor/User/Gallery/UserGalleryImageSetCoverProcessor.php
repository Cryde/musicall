<?php declare(strict_types=1);

namespace App\State\Processor\User\Gallery;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Gallery\UserGalleryImage;
use App\Entity\Image\GalleryImage;
use App\Repository\GalleryImageRepository;
use App\Service\Builder\User\Gallery\UserGalleryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * @implements ProcessorInterface<UserGalleryImage, mixed>
 */
readonly class UserGalleryImageSetCoverProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GalleryImageRepository $galleryImageRepository,
        private UserGalleryBuilder $userGalleryBuilder,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        /** @var UserGalleryImage $data */
        /** @var GalleryImage $image */
        $image = $this->galleryImageRepository->find($uriVariables['id']);

        $gallery = $image->gallery;
        $gallery->coverImage = $image;
        $gallery->updateDatetime = $this->clock->now();

        $this->entityManager->flush();

        return $this->userGalleryBuilder->buildEditFromEntity($gallery);
    }
}
