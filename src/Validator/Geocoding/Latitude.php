<?php

declare(strict_types=1);

namespace App\Validator\Geocoding;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/** A latitude, given as a number or as its text: an ad and a query string send text. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class Latitude extends Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Range(
                notInRangeMessage: 'geocoding.latitude.out_of_range',
                invalidMessage: 'geocoding.latitude.invalid',
                min: -90,
                max: 90,
            ),
        ];
    }
}
