<?php

declare(strict_types=1);

namespace App\Validator\User;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/** A username a member picks, at sign-up or at a rename. Existing accounts are not checked again. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class Username extends Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\NotBlank(message: 'user.username.required'),
            // `\z` and not `$`, which also accepts a line break at the end. `htmlPattern` is what the API documents,
            // for engines that do not know `\z`.
            new Assert\Regex(pattern: '/^[a-zA-Z0-9\._]+\z/', message: 'user.username.invalid_characters', htmlPattern: '[a-zA-Z0-9\._]+'),
            new Assert\Length(min: 3, max: 40, minMessage: 'user.username.too_short', maxMessage: 'user.username.too_long'),
            new UsernameNotReserved(),
        ];
    }
}
