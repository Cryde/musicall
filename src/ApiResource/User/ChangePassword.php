<?php declare(strict_types=1);

namespace App\ApiResource\User;

use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\User\ChangePasswordProcessor;
use App\Validator\User\RateLimitedUserPasswordValidator;
use Symfony\Component\Security\Core\Validator\Constraints as SecurityAssert;
use Symfony\Component\Validator\Constraints as Assert;

#[Post(
    uriTemplate: '/users/change_password',
    openapi: new Operation(tags: ['Users']),
    security: "is_granted('IS_AUTHENTICATED_REMEMBERED')",
    name: 'api_users_change_password_post',
    processor: ChangePasswordProcessor::class
)]
class ChangePassword
{
    #[Assert\NotBlank]
    #[SecurityAssert\UserPassword(message: 'user.change_password.old_password_invalid', service: RateLimitedUserPasswordValidator::class)]
    public string $oldPassword;
    #[Assert\NotBlank]
    #[Assert\Length(min: 8, max: 4096, minMessage: 'user.change_password.too_short')]
    #[Assert\NotCompromisedPassword(skipOnError: true, message: 'user.password.compromised')]
    #[Assert\NotEqualTo(propertyPath: 'oldPassword')]
    public string $newPassword;

    public function getOldPassword(): string
    {
        return $this->oldPassword;
    }

    public function getNewPassword(): string
    {
        return $this->newPassword;
    }
}
