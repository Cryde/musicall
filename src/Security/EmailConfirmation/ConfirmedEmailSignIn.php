<?php

declare(strict_types=1);

namespace App\Security\EmailConfirmation;

use App\Entity\User;
use App\Http\QueuedCookies;
use App\Security\UserChecker;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/** Logs someone in as they confirm their email, from the browser they signed up in (#1616). */
readonly class ConfirmedEmailSignIn
{
    public function __construct(
        private EmailConfirmationCookie $emailConfirmationCookie,
        private UserChecker $userChecker,
        // The handler of the password login, so the session is the same one.
        #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_success')]
        private AuthenticationSuccessHandler $loginSuccessHandler,
        private LoggerInterface $logger,
        private QueuedCookies $queuedCookies,
    ) {
    }

    public function signIn(User $user, Request $request): void
    {
        if (!$this->emailConfirmationCookie->provesAccessTo($user, $request)) {
            return;
        }

        try {
            // No firewall runs it here: a suspended account is refused as at the password login.
            $this->userChecker->checkPostAuth($user);
        } catch (AuthenticationException) {
            return;
        }

        try {
            $sessionCookies = $this->loginSuccessHandler->handleAuthenticationSuccess($user)->headers->getCookies();
        } catch (\Throwable $throwable) {
            // The email is confirmed and its code spent: an error here would read as a refused code. They log in by hand.
            $this->logger->error('Could not open a session after an email confirmation', ['exception' => $throwable, 'user_id' => $user->id]);

            return;
        }

        $this->queuedCookies->queue($request, $this->emailConfirmationCookie->createCleared(), ...$sessionCookies);
    }
}
