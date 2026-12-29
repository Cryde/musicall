<?php

declare(strict_types=1);

namespace App\Validator\BandSpace\Chat;

use App\ApiResource\BandSpace\Chat\ChatPollSlotCreate;
use App\Date\AgendaSlot;
use App\Service\BandSpace\AgendaDateRules;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class UpcomingSlotValidator extends ConstraintValidator
{
    public function __construct(
        private readonly AgendaDateRules $dateRules,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UpcomingSlot) {
            throw new UnexpectedTypeException($constraint, UpcomingSlot::class);
        }
        if (!$value instanceof ChatPollSlotCreate) {
            throw new UnexpectedValueException($value, ChatPollSlotCreate::class);
        }

        $slot = $value->toSlot();
        if ($slot instanceof AgendaSlot && $this->dateRules->hasPassed($slot)) {
            $this->context->buildViolation($constraint->message)
                ->atPath('startDatetime')
                ->setCode(UpcomingSlot::PASSED_CODE)
                ->addViolation();
        }
    }
}
