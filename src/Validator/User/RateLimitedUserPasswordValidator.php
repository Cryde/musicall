<?php

declare(strict_types=1);

namespace App\Validator\User;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;

/**
 * Symfony's UserPassword check, counted per account (#1578). Counted here and not in a processor, which a wrong
 * password never reaches.
 */
class RateLimitedUserPasswordValidator extends ConstraintValidator
{
    public function __construct(
        #[Autowire(service: 'security.validator.user_password')]
        private readonly ConstraintValidatorInterface $userPasswordValidator,
        private readonly Security $security,
        #[Target('current_password_check')]
        private readonly RateLimiterFactoryInterface $currentPasswordCheckLimiter,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        /** @var User $user */
        $user = $this->security->getUser();
        $this->currentPasswordCheckLimiter->create($user->id)->consume()->ensureAccepted();

        $this->userPasswordValidator->validateInContext($value, $constraint, $this->context);
    }
}
