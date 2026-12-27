<?php

declare(strict_types=1);

namespace App\Security\Native;

use App\EventListener\MercureSubscriberCookieListener;
use Gesdinet\JWTRefreshTokenBundle\EventListener\AttachRefreshTokenOnSuccessListener;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Hands a native client its session in the response body, and leaves it no cookies at all.
 *
 * The JWT is already there: the native firewalls use a success handler built with no cookie
 * providers, so Lexik never splits it. What is left is what the other listeners on this event
 * attach, the refresh token from gesdinet and the Mercure subscriber token from ours, both of which
 * are cookies because a browser is the only thing that can hold them for free.
 *
 * Done here rather than on kernel.response because this is the moment the values exist as objects:
 * setData() is the sanctioned way to add a body field, and the response has not been rendered. A
 * response listener would instead have to reassemble `jwt_hp . '.' . jwt_s` by hand, which
 * re-implements JWTSplitter in reverse and hard-codes today's `split:` configuration, and it would
 * leave the credentials sitting in Set-Cookie for the whole of the meantime.
 */
#[AsEventListener(
    event: Events::AUTHENTICATION_SUCCESS,
    after: [AttachRefreshTokenOnSuccessListener::class, MercureSubscriberCookieListener::class],
)]
final readonly class NativeCredentialsInBodyListener
{
    /**
     * The credential cookies a session is made of, and the body field that carries each one instead.
     */
    private const array FIELD_BY_COOKIE = [
        'refresh_token' => 'refresh_token',
        // The Mercure 1.0 cookie (#1153). Same body field as before, so the app sees no change.
        '__Secure-mercure_access_token' => 'mercure_authorization',
    ];

    public function __construct(
        private RequestStack $requestStack,
        private LoggerInterface $logger,
        private NativeSurface $nativeSurface,
    ) {
    }

    public function __invoke(AuthenticationSuccessEvent $event): void
    {
        // The event carries no request, so the surface is read off the stack, as
        // MercureSubscriberCookieListener already does for the same reason.
        if (!$this->nativeSurface->covers($this->requestStack->getCurrentRequest())) {
            return;
        }

        $response = $event->getResponse();
        $data = $event->getData();

        foreach ($response->headers->getCookies() as $cookie) {
            $field = self::FIELD_BY_COOKIE[$cookie->getName()] ?? null;

            if ($field === null) {
                // Removed either way: "no Set-Cookie on the native surface" is the invariant and
                // does not bend for a name this class has not been told about. Logged because the
                // client then silently lacks a credential it was meant to get, and the alternative
                // is discovering that as a feature which does not work on mobile.
                $this->logger->warning('A native authentication response carried an unknown credential cookie, which was dropped rather than returned', [
                    'cookie' => $cookie->getName(),
                ]);
            } else {
                $data[$field] = $cookie->getValue();
            }

            // removeCookie() unsets it from the bag. clearCookie() would instead emit an expiring
            // one, which is still a Set-Cookie header.
            $response->headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }

        $event->setData($data);

        // The web's credentials travel in Set-Cookie, which is never cached. These travel in a body,
        // which is.
        $response->headers->set('Cache-Control', 'no-store, private');
    }
}
