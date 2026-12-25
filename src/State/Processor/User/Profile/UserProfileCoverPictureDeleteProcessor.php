<?php

declare(strict_types=1);

namespace App\State\Processor\User\Profile;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Image\UserProfileCoverPicture;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @implements ProcessorInterface<UserProfileCoverPicture, null>
 */
readonly class UserProfileCoverPictureDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private StoredFileRemover $storedFileRemover,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        /** @var UserProfileCoverPicture $data */
        $profile = $data->profile;
        assert($profile !== null);

        // Detach cover picture from profile
        $profile->coverPicture = null;
        $this->entityManager->flush();

        $files = $this->storedFileRemover->pathsOf($data);
        $this->entityManager->remove($data);
        $this->entityManager->flush();
        $this->storedFileRemover->removeOrLog($files);

        return null;
    }
}
