<?php

declare(strict_types=1);

namespace App\Validator\Geocoding;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/** A longitude, given as a number or as its text: an ad and a query string send text. */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
class Longitude extends Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Range(
                notInRangeMessage: 'geocoding.longitude.out_of_range',
                invalidMessage: 'geocoding.longitude.invalid',
                min: -180,
                max: 180,
            ),
        ];
    }
}
