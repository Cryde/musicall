<?php declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Spends one hit of a rate limiter, and past the limit answers a 429 that says when to come back: the
 * `RateLimitExceededException` of `ensureAccepted()` maps to a 429 without `Retry-After`.
 */
final class RateLimitedAccess
{
    /** @throws TooManyRequestsHttpException */
    public static function consume(RateLimiterFactoryInterface $limiterFactory, string $key, string $refusal = 'Rate Limit Exceeded'): void
    {
        $limit = $limiterFactory->create($key)->consume();
        if ($limit->isAccepted()) {
            return;
        }

        throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()), $refusal);
    }
}
