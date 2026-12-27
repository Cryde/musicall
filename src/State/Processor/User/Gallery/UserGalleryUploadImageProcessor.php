<?php declare(strict_types=1);

namespace App\State\Processor\User\Gallery;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Gallery\UserGalleryImage;
use App\ApiResource\User\Gallery\UserGalleryUploadImage;
use App\Entity\Gallery;
use App\Entity\Image\GalleryImage;
use App\Repository\GalleryRepository;
use App\Service\Builder\User\Gallery\UserGalleryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * @implements ProcessorInterface<UserGalleryUploadImage, UserGalleryImage>
 */
readonly class UserGalleryUploadImageProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserGalleryBuilder $userGalleryBuilder,
        private GalleryRepository $galleryRepository,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserGalleryImage
    {
        /** @var UserGalleryUploadImage $data */
        /** @var Gallery $gallery */
        $gallery = $this->galleryRepository->find($uriVariables['id']);

        $galleryImage = new GalleryImage();
        $galleryImage->setImageFile($data->imageFile);
        $galleryImage->gallery = $gallery;

        $gallery->addImage($galleryImage);
        $gallery->updateDatetime = $this->clock->now();

        $this->entityManager->persist($galleryImage);
        $this->entityManager->flush();

        return $this->userGalleryBuilder->buildImageFromEntity($galleryImage);
    }
}
