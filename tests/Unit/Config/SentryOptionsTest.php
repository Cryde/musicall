<?php

declare(strict_types=1);

namespace App\Tests\Unit\Config;

use App\Privacy\SentryTraceMask;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * What leaves for Sentry, and how much of it (#1589). SentryBundle is only registered in prod, so nothing else
 * in the suite would notice one of these lines going missing.
 */
class SentryOptionsTest extends TestCase
{
    public function test_a_request_body_is_never_sent(): void
    {
        $this->assertSame('never', $this->sentry()['options']['max_request_body_size']);
    }

    public function test_one_request_in_five_is_traced_except_the_401s_and_404s(): void
    {
        $this->assertSame(
            [
                'enabled' => true,
                'dbal' => ['ignore_prepare_spans' => true],
                'twig' => false,
                'cache' => false,
            ],
            $this->sentry()['tracing'],
        );
        $this->assertSame(0.2, $this->sentry()['options']['traces_sample_rate']);
        $this->assertSame([401, 404], $this->sentry()['options']['trace_ignore_status_codes']);
    }

    /** Off by default, and then a request sent with `sentry-trace: <id>-<id>-1` is traced whatever the rate. */
    public function test_a_caller_cannot_choose_to_be_traced(): void
    {
        $this->assertTrue($this->sentry()['options']['strict_trace_continuation']);
    }

    public function test_a_trace_leaves_without_its_url_and_is_not_announced_to_the_services_we_call(): void
    {
        $this->assertSame(SentryTraceMask::class, $this->sentry()['options']['before_send_transaction']);
        $this->assertSame([], $this->sentry()['options']['trace_propagation_targets']);
    }

    /**
     * @return array<string, mixed>
     */
    private function sentry(): array
    {
        // sentry.yaml holds a `!php/const`.
        return Yaml::parseFile(dirname(__DIR__, 3) . '/config/packages/sentry.yaml', Yaml::PARSE_CONSTANT)['when@prod']['sentry'];
    }
}
