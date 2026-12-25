<?php

declare(strict_types=1);

namespace App\Validator;

/** The largest number an INTEGER column holds: the database refuses a bigger one, so the input has to first. */
final class IntegerColumn
{
    public const int MAX = 2_147_483_647;
}
