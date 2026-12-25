<?php declare(strict_types=1);

namespace App\State\Processor\User\Gallery;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Gallery;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<Gallery, null>
 */
readonly class UserGalleryDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StoredFileRemover $storedFileRemover,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        /** @var Gallery $data */
        $files = $this->storedFileRemover->pathsOf(...$data->images);
        // One transaction, so a deletion that fails leaves the gallery its cover.
        $this->entityManager->wrapInTransaction(function () use ($data): void {
            // The gallery and its cover point at each other: Doctrine has no order to delete them in until one lets go.
            $data->coverImage = null;
            $this->entityManager->flush();

            $this->entityManager->remove($data);
        });
        $this->storedFileRemover->removeOrLog($files);

        return null;
    }
}
