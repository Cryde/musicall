<?php

declare(strict_types=1);

namespace App\State\Processor\Teacher;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Teacher\TeacherProfileMedia;
use App\Entity\Service\ServiceMedia;
use App\Repository\Service\ServiceMediaRepository;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<TeacherProfileMedia, void>
 */
readonly class TeacherProfileMediaDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StoredFileRemover $storedFileRemover,
        private ServiceMediaRepository $mediaRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        /** @var TeacherProfileMedia $data */
        $media = $this->mediaRepository->find($data->id);

        if ($media instanceof ServiceMedia) {
            $files = $this->storedFileRemover->pathsOf($media);
            $this->entityManager->remove($media);
            $this->entityManager->flush();
            $this->storedFileRemover->removeOrLog($files);
        }
    }
}
