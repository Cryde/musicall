<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Security\Native\NativeSurface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;

readonly class AuthenticationFailureHandler
{
    public function __construct(private EmailConfirmationCookie $emailConfirmationCookie)
    {
    }

    public function onAuthenticationFailure(AuthenticationFailureEvent $event): void
    {
        $exception = $event->getException();

        $target = $exception instanceof CustomUserMessageAccountStatusException
            ? $exception
            : ($exception->getPrevious() instanceof CustomUserMessageAccountStatusException ? $exception->getPrevious() : null);

        if ($target instanceof CustomUserMessageAccountStatusException && $target->getMessageKey() === SuspensionChecker::MESSAGE_KEY) {
            $event->setResponse(new JsonResponse([
                'code' => Response::HTTP_UNAUTHORIZED,
                'message' => SuspensionChecker::MESSAGE_KEY,
            ], Response::HTTP_UNAUTHORIZED));

            return;
        }

        if ($target instanceof CustomUserMessageAccountStatusException && $target->getMessageKey() === 'account_not_verified') {
            $user = $target->getUser();
            $response = new JsonResponse([
                'code' => Response::HTTP_UNAUTHORIZED,
                'message' => 'account_not_verified',
                'email' => $user instanceof User ? $user->email : null,
            ], Response::HTTP_UNAUTHORIZED);
            // Their password was right, so confirming the email from this browser may log them in (#1616).
            if ($user instanceof User && !NativeSurface::covers($event->getRequest())) {
                $response->headers->setCookie($this->emailConfirmationCookie->createFor($user));
            }

            $event->setResponse($response);
        }
    }
}
