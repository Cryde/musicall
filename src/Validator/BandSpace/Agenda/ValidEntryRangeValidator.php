<?php

declare(strict_types=1);

namespace App\Validator\BandSpace\Agenda;

use App\ApiResource\BandSpace\AgendaEntryCreate;
use App\ApiResource\BandSpace\AgendaEntryResource;
use App\Date\CalendarDay;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class ValidEntryRangeValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ValidEntryRange) {
            throw new UnexpectedTypeException($constraint, ValidEntryRange::class);
        }
        if ($value === null) {
            return;
        }
        if (!$value instanceof AgendaEntryCreate && !$value instanceof AgendaEntryResource) {
            throw new UnexpectedValueException($value, AgendaEntryCreate::class);
        }

        // A start left out of the body is uninitialized, and NotBlank reports it.
        $start = $value->eventDatetime ?? null;
        $end = $value->endDatetime;

        $outOfRange = array_filter(
            ['eventDatetime' => $start, 'endDatetime' => $end],
            fn (?\DateTimeImmutable $date): bool => $date instanceof \DateTimeImmutable && !$this->isStorable($date),
        );
        foreach (array_keys($outOfRange) as $property) {
            $this->context->buildViolation($constraint->yearOutOfRangeMessage)
                ->atPath($property)
                ->setCode(ValidEntryRange::YEAR_OUT_OF_RANGE_CODE)
                ->addViolation();
        }

        if ($outOfRange !== [] || $start === null || $end === null) {
            return;
        }

        if ($end <= $start) {
            $this->context->buildViolation($constraint->endBeforeStartMessage)
                ->atPath('endDatetime')
                ->setCode(GreaterThan::TOO_LOW_ERROR)
                ->addViolation();
        }
    }

    /** An all day entry stores the caller's own day, any other one its instant in UTC: both years have to fit. */
    private function isStorable(\DateTimeImmutable $date): bool
    {
        return CalendarDay::parse($date->format('Y-m-d')) instanceof \DateTimeImmutable
            && CalendarDay::parse($date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d')) instanceof \DateTimeImmutable;
    }
}
