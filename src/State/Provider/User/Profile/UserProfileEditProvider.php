<?php

declare(strict_types=1);

namespace App\State\Provider\User\Profile;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\User\Profile\UserProfileEdit;
use App\Entity\User;
use App\Entity\User\UserProfile;
use App\Service\User\DisplayNameRules;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Symfony\Bundle\SecurityBundle\Security;
use Vich\UploaderBundle\Templating\Helper\UploaderHelper;

/**
 * @implements ProviderInterface<UserProfileEdit>
 */
readonly class UserProfileEditProvider implements ProviderInterface
{
    public function __construct(
        private Security $security,
        private UploaderHelper $uploaderHelper,
        private CacheManager $cacheManager,
        private DisplayNameRules $displayNameRules,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UserProfileEdit
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $profile = $user->profile;

        return $this->buildFromEntity($user, $profile);
    }

    private function buildFromEntity(User $user, UserProfile $profile): UserProfileEdit
    {
        $dto = new UserProfileEdit();

        // As a save would store it: a name from before the rules (#1118) may not be normalized.
        $dto->displayName = $this->displayNameRules->normalize($profile->displayName);
        $dto->bio = $profile->bio;
        $dto->location = $profile->location;
        $dto->latitude = $profile->latitude;
        $dto->longitude = $profile->longitude;
        $dto->isPublic = $profile->isPublic;

        if ($user->profilePicture && $path = $this->uploaderHelper->asset($user->profilePicture, 'imageFile')) {
            $dto->profilePictureUrl = $this->cacheManager->getBrowserPath($path, 'user_profile_picture_small');
        }

        if ($profile->coverPicture && $path = $this->uploaderHelper->asset($profile->coverPicture, 'imageFile')) {
            $dto->coverPictureUrl = $this->cacheManager->getBrowserPath($path, 'user_cover_picture');
        }

        return $dto;
    }
}
