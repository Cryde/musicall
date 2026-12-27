<?php declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\RateLimitedAccess;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\PhpUnit\Attribute\TimeSensitive;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\Policy\FixedWindowLimiter;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

class RateLimitedAccessTest extends TestCase
{
    #[TimeSensitive(RateLimitedAccess::class)]
    #[TimeSensitive(FixedWindowLimiter::class)]
    public function test_the_refusal_says_when_to_come_back(): void
    {
        ClockMock::withClockMock(strtotime('2026-12-27 10:00:00'));
        $limiterFactory = $this->limiterFactory();
        new RateLimitedAccess()->consume($limiterFactory, 'someone');
        ClockMock::sleep(600);

        try {
            new RateLimitedAccess()->consume($limiterFactory, 'someone', 'too_many');
            $this->fail('The second hit of the hour is refused.');
        } catch (TooManyRequestsHttpException $refusal) {
            $this->assertSame(429, $refusal->getStatusCode());
            $this->assertSame('too_many', $refusal->getMessage());
            $this->assertSame(['Retry-After' => 3000], $refusal->getHeaders());
        }
    }

    public function test_each_key_has_its_own_budget(): void
    {
        $limiterFactory = $this->limiterFactory();
        new RateLimitedAccess()->consume($limiterFactory, 'someone');

        $this->expectNotToPerformAssertions();
        new RateLimitedAccess()->consume($limiterFactory, 'somebody else');
    }

    private function limiterFactory(): RateLimiterFactory
    {
        return new RateLimiterFactory(
            ['id' => 'test', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 hour'],
            new InMemoryStorage(),
        );
    }
}
