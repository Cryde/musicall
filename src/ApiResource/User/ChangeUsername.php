<?php

declare(strict_types=1);

namespace App\ApiResource\User;

use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation;
use App\State\Processor\User\ChangeUsernameProcessor;
use App\Validator\User\Username;
use App\Validator\User\UsernameChangeThrottle;

#[Post(
    uriTemplate: '/users/change_username',
    openapi: new Operation(tags: ['Users']),
    security: "is_granted('IS_AUTHENTICATED_REMEMBERED')",
    name: 'api_users_change_username_post',
    processor: ChangeUsernameProcessor::class
)]
#[UsernameChangeThrottle]
class ChangeUsername
{
    #[Username]
    public string $newUsername;
}
