<?php declare(strict_types=1);

namespace App\State\Processor\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Image\UserProfilePicture;
use App\Entity\User;
use App\Service\File\StoredFileReplacer;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProcessorInterface<UserProfilePicture, UserProfilePicture>
 */
class UserProfilePictureProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly Security           $security,
        private readonly StoredFileReplacer $storedFileReplacer,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): UserProfilePicture
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $data->user = $user;
        $this->storedFileReplacer->replace(
            ['user' => $user],
            $user->profilePicture,
            $data,
            'imageFile',
            static function (?UserProfilePicture $picture) use ($user): void {
                $user->profilePicture = $picture;
            },
        );

        return $data;
    }
}
