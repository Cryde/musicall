<?php

declare(strict_types=1);

namespace App\Validator\Publication;

use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class SluggableTagLabelValidator extends ConstraintValidator
{
    public const string NO_LETTER_OR_DIGIT_ERROR = 'music_all_f08e3cb2-e82b-492f-94fa-827a7d7dd197';

    public function __construct(private readonly SluggerInterface $slugger)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof SluggableTagLabel) {
            throw new UnexpectedTypeException($constraint, SluggableTagLabel::class);
        }
        if ($value === null || $value === '') {
            return;
        }
        if (!is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if ($this->slugger->slug($value)->isEmpty()) {
            $this->context->buildViolation($constraint->message)
                ->setCode(self::NO_LETTER_OR_DIGIT_ERROR)
                ->addViolation();
        }
    }
}
