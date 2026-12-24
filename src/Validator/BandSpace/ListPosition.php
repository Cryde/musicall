<?php

declare(strict_types=1);

namespace App\Validator\BandSpace;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/** The place of an item among its siblings, sent by the client. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class ListPosition extends Compound
{
    /** Well under what the INTEGER column holds, since a new item takes the highest position plus one. */
    public const int MAX = 1_000_000_000;

    protected function getConstraints(array $options): array
    {
        return [
            new Assert\PositiveOrZero(message: 'common.position.positive_or_zero'),
            new Assert\LessThanOrEqual(self::MAX, message: 'common.position.too_high'),
        ];
    }
}
