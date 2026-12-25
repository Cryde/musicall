<?php

declare(strict_types=1);

namespace App\Validator\User;

use App\Service\User\DisplayNameRules;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class UsernameNotReservedValidator extends ConstraintValidator
{
    public const string RESERVED_ERROR = 'music_all_2172c2bd-5a9d-4f22-a559-c124290980a6';

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UsernameNotReserved) {
            throw new UnexpectedTypeException($constraint, UsernameNotReserved::class);
        }
        if ($value === null || $value === '') {
            return;
        }
        if (!is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if (DisplayNameRules::isReserved($value)) {
            $this->context->buildViolation($constraint->message)
                ->setCode(self::RESERVED_ERROR)
                ->addViolation();
        }
    }
}
