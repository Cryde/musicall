<?php declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\QueuedCookies;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

class QueuedCookiesTest extends TestCase
{
    public function test_nothing_is_queued_on_a_new_request(): void
    {
        $this->assertSame([], new QueuedCookies()->of(new Request()));
    }

    public function test_a_second_queue_keeps_the_cookies_of_the_first(): void
    {
        $request = new Request();
        $header = Cookie::create('jwt_hp', 'header');
        $signature = Cookie::create('jwt_s', 'signature');
        $refresh = Cookie::create('refresh_token', 'refresh');

        $queuedCookies = new QueuedCookies();
        $queuedCookies->queue($request, $header, $signature);
        $queuedCookies->queue($request, $refresh);

        $this->assertSame([$header, $signature, $refresh], $queuedCookies->of($request));
    }
}
