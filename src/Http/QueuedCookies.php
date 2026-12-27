<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The cookies an API Platform processor wants on the response, which it never holds: they wait on the request until
 * QueuedCookiesListener sets them.
 */
readonly class QueuedCookies
{
    private const string REQUEST_ATTRIBUTE = '_queued_cookies';

    public function queue(Request $request, Cookie ...$cookies): void
    {
        $request->attributes->set(self::REQUEST_ATTRIBUTE, [...$this->of($request), ...$cookies]);
    }

    /** @return array<Cookie> */
    public function of(Request $request): array
    {
        return $request->attributes->all(self::REQUEST_ATTRIBUTE);
    }
}
