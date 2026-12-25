<?php declare(strict_types=1);

namespace App\Privacy;

use Sentry\Event;

/**
 * Names a trace by its route and the services it calls by their host, never by a URL (#1589): a URL can hold a
 * share or reset token, a visitor's position (Photon) or the start of a password's hash (Have I Been Pwned).
 */
final class SentryTraceMask
{
    public function __invoke(Event $trace): Event
    {
        $trace->setRequest([]);

        $context = $trace->getContexts()['trace'] ?? [];
        unset($context['data']['http.url']);
        $trace->setContext('trace', $context);

        // The calls we make, and the sub-request that renders an error: it repeats the URL that failed.
        foreach ($trace->getSpans() as $span) {
            $url = $span->getData('http.url');
            if (!is_string($url)) {
                continue;
            }

            $host = parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST);
            $span->setDescription($span->getData('http.request.method') . ' ' . ($span->getData('route') ?? $host));
            $span->setData(['http.url' => $host, 'http.query' => null]);
        }

        return $trace;
    }
}
