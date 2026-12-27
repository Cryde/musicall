<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Locale\RequestLocaleResolver;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Security\Native\NativeSurface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Response\JWTAuthenticationFailureResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Contracts\Translation\TranslatorInterface;

readonly class AuthenticationFailureHandler
{
    public function __construct(
        private EmailConfirmationCookie $emailConfirmationCookie,
        private RequestLocaleResolver $localeResolver,
        private TranslatorInterface $translator,
        private NativeSurface $nativeSurface,
    ) {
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
            if ($user instanceof User && !$this->nativeSurface->covers($event->getRequest())) {
                $response->headers->setCookie($this->emailConfirmationCookie->createFor($user));
            }

            $event->setResponse($response);

            return;
        }

        $this->translateForPage($event);
    }

    /**
     * The firewall answers before RequestLocaleListener runs, so its refusals are in French on the English page.
     * Only for the header the web sends: the mobile app keeps the sentence it has always had.
     */
    private function translateForPage(AuthenticationFailureEvent $event): void
    {
        $pageLocale = $this->localeResolver->enabledOrNull($event->getRequest()?->headers->get(RequestLocaleResolver::HEADER));
        $response = $event->getResponse();
        if ($pageLocale === null || !$response instanceof JWTAuthenticationFailureResponse) {
            return;
        }

        $exception = $event->getException();
        $response->setMessage($this->translator->trans($exception->getMessageKey(), $exception->getMessageData(), 'security', $pageLocale));
    }
}
