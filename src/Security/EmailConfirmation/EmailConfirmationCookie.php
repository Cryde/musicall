<?php

declare(strict_types=1);

namespace App\Security\EmailConfirmation;

use App\Entity\User;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Security\Core\Signature\Exception\ExpiredSignatureException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Core\Signature\SignatureHasher;

/**
 * Proves that this browser signed up for an account, or gave its password, while its email was not confirmed (#1616).
 * Confirming the email then opens a session. The code alone must not: anyone can sign up with somebody else's email.
 */
final readonly class EmailConfirmationCookie
{
    public const string NAME = '__Host-email_confirmation';
    private const string PATH = '/'; // what `__Host-` requires
    /** Covers both reminder emails, sent 2 and 4 days after the sign-up at the earliest. */
    private const string LIFETIME = '+7 days';
    private const string SEPARATOR = '.';

    private SignatureHasher $signatureHasher;

    public function __construct(
        PropertyAccessorInterface $propertyAccessor,
        #[Autowire(param: 'kernel.secret')]
        #[\SensitiveParameter]
        string $secret,
        private ClockInterface $clock,
    ) {
        // The password, so that resetting it takes the proof away from whoever signed up with the old one.
        $this->signatureHasher = new SignatureHasher($propertyAccessor, ['id', 'password'], $secret, clock: $clock, purpose: 'email_confirmation');
    }

    public function createFor(User $user): Cookie
    {
        $expires = $this->clock->now()->modify(self::LIFETIME)->getTimestamp();

        return $this->cookie($expires . self::SEPARATOR . $this->signatureHasher->computeSignatureHash($user, $expires), $expires);
    }

    public function createCleared(): Cookie
    {
        return $this->cookie(null, 1);
    }

    public function provesAccessTo(User $user, Request $request): bool
    {
        // Read off the whole bag: a cookie sent as an array is then just not a proof, where getString() would answer a 400.
        $value = $request->cookies->all()[self::NAME] ?? null;
        if (!is_string($value)) {
            return false;
        }
        [$expires, $hash] = explode(self::SEPARATOR, $value, 2) + [1 => ''];

        try {
            $this->signatureHasher->verifySignatureHash($user, (int) $expires, $hash);
        } catch (ExpiredSignatureException|InvalidSignatureException) {
            return false;
        }

        return true;
    }

    private function cookie(?string $value, int $expires): Cookie
    {
        return new Cookie(self::NAME, $value, $expires, self::PATH, secure: true, httpOnly: true, sameSite: Cookie::SAMESITE_STRICT);
    }
}
