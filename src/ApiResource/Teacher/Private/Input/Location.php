<?php

declare(strict_types=1);

namespace App\ApiResource\Teacher\Private\Input;

use App\Validator\Geocoding\Latitude;
use App\Validator\Geocoding\Longitude;
use App\Validator\IntegerColumn;
use Symfony\Component\Validator\Constraints as Assert;

class Location
{
    #[Assert\NotBlank(message: 'profile.teacher.location.type_required')]
    #[Assert\Choice(
        choices: ['teacher_place', 'student_place', 'online'],
        message: 'profile.teacher.location.type_invalid',
    )]
    public ?string $type = null;

    #[Assert\Length(max: 255, maxMessage: 'profile.teacher.location.address_too_long')]
    public ?string $address = null;

    #[Assert\Length(max: 100, maxMessage: 'profile.teacher.location.city_too_long')]
    public ?string $city = null;

    #[Assert\Length(max: 100, maxMessage: 'profile.teacher.location.country_too_long')]
    public ?string $country = null;

    #[Latitude]
    public ?float $latitude = null;

    #[Longitude]
    public ?float $longitude = null;

    #[Assert\PositiveOrZero(message: 'profile.teacher.location.radius_positive')]
    #[Assert\LessThanOrEqual(value: IntegerColumn::MAX, message: 'profile.teacher.location.radius_too_high')]
    public ?int $radius = null;
}
