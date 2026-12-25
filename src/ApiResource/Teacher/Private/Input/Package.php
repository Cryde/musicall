<?php

declare(strict_types=1);

namespace App\ApiResource\Teacher\Private\Input;

use App\Validator\IntegerColumn;
use Symfony\Component\Validator\Constraints as Assert;

class Package
{
    #[Assert\NotBlank(message: 'profile.teacher.package.title_required')]
    #[Assert\Length(max: 100, maxMessage: 'profile.teacher.package.title_too_long')]
    public ?string $title = null;

    public ?string $description = null;

    #[Assert\Positive(message: 'profile.teacher.package.sessions_count_positive')]
    #[Assert\LessThanOrEqual(value: IntegerColumn::MAX, message: 'profile.teacher.package.sessions_count_too_high')]
    public ?int $sessionsCount = null;

    #[Assert\NotNull(message: 'profile.teacher.package.price_required')]
    #[Assert\PositiveOrZero(message: 'profile.teacher.package.price_positive')]
    #[Assert\LessThanOrEqual(value: IntegerColumn::MAX, message: 'profile.teacher.package.price_too_high')]
    public ?int $price = null;
}
