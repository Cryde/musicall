<?php declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * An error met while a file is being sent, the time limit above all, leaves its error page unsent. The page would follow
 * the file's bytes, and a browser resuming the download goes on after it: right size, corrupt file (#1590).
 */
#[AsEventListener(event: 'kernel.response')]
final class InterruptedFileErrorListener
{
    private const string BODY_STARTED_ATTRIBUTE = '_streamed_body_started';

    public function __invoke(ResponseEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $response = $event->getResponse();

        if ($attributes->getBoolean(self::BODY_STARTED_ATTRIBUTE)) {
            $response->setContent('');

            return;
        }

        $sendBody = $response instanceof StreamedResponse ? $response->getCallback() : null;
        if ($sendBody === null) {
            return;
        }
        $response->setCallback(static function () use ($attributes, $sendBody): void {
            $attributes->set(self::BODY_STARTED_ATTRIBUTE, true);
            $sendBody();
        });
    }
}
