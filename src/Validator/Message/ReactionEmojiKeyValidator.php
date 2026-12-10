<?php declare(strict_types=1);

namespace App\Validator\Message;

use App\Service\Message\ReactionEmoji;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

class ReactionEmojiKeyValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof ReactionEmojiKey) {
            throw new UnexpectedTypeException($constraint, ReactionEmojiKey::class);
        }

        if (!is_string($value) || !ReactionEmoji::fromKey($value) instanceof ReactionEmoji) {
            $this->context->buildViolation($constraint->message)
                // Assert\Choice's code, which this constraint replaced: the 422 stays what clients know.
                ->setCode(Choice::NO_SUCH_CHOICE_ERROR)
                ->addViolation();
        }
    }
}
