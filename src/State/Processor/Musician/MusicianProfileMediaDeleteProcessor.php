<?php

declare(strict_types=1);

namespace App\State\Processor\Musician;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Musician\MusicianProfileMedia;
use App\Repository\Musician\MusicianProfileMediaRepository;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<MusicianProfileMedia, void>
 */
readonly class MusicianProfileMediaDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StoredFileRemover $storedFileRemover,
        private MusicianProfileMediaRepository $mediaRepository,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): void
    {
        /** @var MusicianProfileMedia $data */
        $media = $this->mediaRepository->find($data->id);

        if ($media instanceof \App\Entity\Musician\MusicianProfileMedia) {
            $files = $this->storedFileRemover->pathsOf($media);
            $this->entityManager->remove($media);
            $this->entityManager->flush();
            $this->storedFileRemover->removeOrLog($files);
        }
    }
}
