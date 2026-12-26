<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Sets the cookies queued by an API Platform processor, which returns a resource and never holds the response. */
#[AsEventListener(event: 'kernel.response')]
final class QueuedCookiesListener
{
    private const string REQUEST_ATTRIBUTE = '_queued_cookies';

    public static function queue(Request $request, Cookie ...$cookies): void
    {
        $request->attributes->set(self::REQUEST_ATTRIBUTE, [...$request->attributes->all(self::REQUEST_ATTRIBUTE), ...$cookies]);
    }

    public function __invoke(ResponseEvent $event): void
    {
        foreach ($event->getRequest()->attributes->all(self::REQUEST_ATTRIBUTE) as $cookie) {
            $event->getResponse()->headers->setCookie($cookie);
        }
    }
}
