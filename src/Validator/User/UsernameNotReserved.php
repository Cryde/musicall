<?php

declare(strict_types=1);

namespace App\Validator\User;

use Symfony\Component\Validator\Constraint;

/** The names DisplayNameRules keeps for the site itself. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class UsernameNotReserved extends Constraint
{
    public string $message = 'user.username.reserved';
}
