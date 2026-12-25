<?php declare(strict_types=1);

namespace App\Tests\Unit\Privacy;

use App\Privacy\SentryTraceMask;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\Tracing\Span;
use Sentry\Tracing\SpanContext;

class SentryTraceMaskTest extends TestCase
{
    private const string SHARE_URL = 'https://www.musicall.test/api/shares/a-live-token/download';

    public function test_a_trace_keeps_its_route_and_loses_its_url(): void
    {
        $trace = Event::createTransaction();
        $trace->setTransaction('GET api_share_download');
        $trace->setRequest(['url' => self::SHARE_URL, 'method' => 'GET', 'headers' => ['Referer' => [self::SHARE_URL]]]);
        $trace->setContext('trace', ['op' => 'http.server', 'data' => [
            'http.url' => self::SHARE_URL,
            'http.response.status_code' => 200,
            'route' => 'api_share_download',
        ]]);

        $masked = new SentryTraceMask()($trace);

        $this->assertSame('GET api_share_download', $masked->getTransaction());
        $this->assertSame([], $masked->getRequest());
        $this->assertSame([
            'trace' => ['op' => 'http.server', 'data' => [
                'http.response.status_code' => 200,
                'route' => 'api_share_download',
            ]],
        ], $masked->getContexts());
    }

    public function test_the_sub_request_that_renders_an_error_loses_its_url_too(): void
    {
        $errorPage = $this->span('http.server', 'GET ' . self::SHARE_URL, [
            'http.request.method' => 'GET',
            'http.url' => self::SHARE_URL,
            'route' => 'api_share_download',
        ]);

        new SentryTraceMask()(Event::createTransaction()->setSpans([$errorPage]));

        $this->assertSame('GET api_share_download', $errorPage->getDescription());
        $this->assertSame([
            'http.request.method' => 'GET',
            'http.url' => 'https://www.musicall.test',
            'route' => 'api_share_download',
            'http.query' => null,
        ], $errorPage->getData());
    }

    public function test_a_call_to_another_service_keeps_its_host_only(): void
    {
        $call = $this->span('http.client', 'GET https://photon.komoot.io/reverse', [
            'http.request.method' => 'GET',
            'http.url' => 'https://photon.komoot.io/reverse',
            'http.query' => 'lat=50.63&lon=5.57',
        ]);

        new SentryTraceMask()(Event::createTransaction()->setSpans([$call]));

        $this->assertSame('GET https://photon.komoot.io', $call->getDescription());
        $this->assertSame([
            'http.request.method' => 'GET',
            'http.url' => 'https://photon.komoot.io',
            'http.query' => null,
        ], $call->getData());
    }

    public function test_a_query_span_is_left_alone(): void
    {
        $query = $this->span('db.sql.execute', 'SELECT id FROM publication WHERE slug = ?', ['db.system' => 'mysql']);

        new SentryTraceMask()(Event::createTransaction()->setSpans([$query]));

        $this->assertSame('SELECT id FROM publication WHERE slug = ?', $query->getDescription());
        $this->assertSame(['db.system' => 'mysql'], $query->getData());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function span(string $operation, string $description, array $data): Span
    {
        return new Span(SpanContext::make()->setOp($operation)->setDescription($description)->setData($data));
    }
}
