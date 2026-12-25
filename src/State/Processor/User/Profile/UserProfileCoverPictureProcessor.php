<?php

declare(strict_types=1);

namespace App\State\Processor\User\Profile;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\User\Profile\UserProfileCoverPictureUpload;
use App\Entity\Image\UserProfileCoverPicture;
use App\Entity\User;
use App\Service\File\StoredFileReplacer;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProcessorInterface<UserProfileCoverPictureUpload, UserProfileCoverPictureUpload>
 */
readonly class UserProfileCoverPictureProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private StoredFileReplacer $storedFileReplacer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserProfileCoverPictureUpload
    {
        /** @var UserProfileCoverPictureUpload $data */
        /** @var User $user */
        $user = $this->security->getUser();
        $profile = $user->profile;

        // Create new cover picture entity from the uploaded data
        $coverPicture = new UserProfileCoverPicture();
        $coverPicture->setImageFile($data->imageFile);
        $coverPicture->profile = $profile;

        $this->storedFileReplacer->replace(
            ['profile' => $profile],
            $profile->coverPicture,
            $coverPicture,
            'imageFile',
            static function (?UserProfileCoverPicture $cover) use ($profile): void {
                $profile->coverPicture = $cover;
            },
        );

        return $data;
    }
}
