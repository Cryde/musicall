<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Http\QueuedCookies;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/** Sets the cookies queued by an API Platform processor, which returns a resource and never holds the response. */
#[AsEventListener(event: 'kernel.response')]
final readonly class QueuedCookiesListener
{
    public function __construct(
        private QueuedCookies $queuedCookies,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        foreach ($this->queuedCookies->of($event->getRequest()) as $cookie) {
            $event->getResponse()->headers->setCookie($cookie);
        }
    }
}
