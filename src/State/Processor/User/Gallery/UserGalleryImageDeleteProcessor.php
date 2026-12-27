<?php declare(strict_types=1);

namespace App\State\Processor\User\Gallery;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Image\GalleryImage;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * @implements ProcessorInterface<GalleryImage, null>
 */
readonly class UserGalleryImageDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StoredFileRemover $storedFileRemover,
        private ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        /** @var GalleryImage $data */
        $files = $this->storedFileRemover->pathsOf($data);
        $gallery = $data->gallery;
        $gallery->removeImage($data);
        $gallery->updateDatetime = $this->clock->now();

        $this->entityManager->remove($data);
        $this->entityManager->flush();
        $this->storedFileRemover->removeOrLog($files);

        return null;
    }
}
