<?php

declare(strict_types=1);

namespace App\Tests\Integration\State\Provider\Admin\Dashboard;

use ApiPlatform\Metadata\Get;
use App\ApiResource\Admin\Dashboard\GeneralDashboardMetrics;
use App\State\Provider\Admin\Dashboard\GeneralDashboardMetricsProvider;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Without a request: the admin who reads the dashboard counts as active today, which would hide the days without anybody. */
#[ResetDatabase]
class GeneralDashboardMetricsProviderTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string NOW = '2026-06-15 10:00:00';
    // 00:30 on the 15th in Paris, still the 14th in UTC.
    private const string JUST_PAST_MIDNIGHT_IN_PARIS = '2026-06-14 22:30:00';

    /** @return iterable<string, array{string, string, float}> */
    public static function visitsAroundTheStartOfTheDay(): iterable
    {
        yield 'a second before midnight' => [self::NOW, '2026-06-14 23:59:59', 50.0];
        yield 'at midnight' => [self::NOW, '2026-06-15 00:00:00', 100.0];
        yield 'a second after midnight' => [self::NOW, '2026-06-15 00:00:01', 100.0];
        yield 'the day is the one of UTC, before its midnight' => [self::JUST_PAST_MIDNIGHT_IN_PARIS, '2026-06-13 23:59:59', 50.0];
        yield 'the day is the one of UTC, at its midnight' => [self::JUST_PAST_MIDNIGHT_IN_PARIS, '2026-06-14 00:00:00', 100.0];
    }

    #[DataProvider('visitsAroundTheStartOfTheDay')]
    public function test_a_daily_active_was_seen_since_midnight(string $now, string $lastSeen, float $ratio): void
    {
        $this->memberSeen('always_there', $now);
        $this->memberSeen('visitor', $lastSeen);

        $this->assertSame($ratio, $this->metricsAt($now)->dauMauRatio);
    }

    /** @return iterable<string, array{string, string, float}> */
    public static function visitsAround30DaysAgo(): iterable
    {
        yield 'a second before midnight' => [self::NOW, '2026-05-15 23:59:59', 100.0];
        yield 'at midnight' => [self::NOW, '2026-05-16 00:00:00', 50.0];
        yield 'a second after midnight' => [self::NOW, '2026-05-16 00:00:01', 50.0];
        yield 'the day is the one of UTC, before its midnight' => [self::JUST_PAST_MIDNIGHT_IN_PARIS, '2026-05-14 23:59:59', 100.0];
        yield 'the day is the one of UTC, at its midnight' => [self::JUST_PAST_MIDNIGHT_IN_PARIS, '2026-05-15 00:00:00', 50.0];
    }

    #[DataProvider('visitsAround30DaysAgo')]
    public function test_a_monthly_active_was_seen_since_midnight_30_days_ago(string $now, string $lastSeen, float $ratio): void
    {
        $this->memberSeen('always_there', $now);
        $this->memberSeen('visitor', $lastSeen);

        $this->assertSame($ratio, $this->metricsAt($now)->dauMauRatio);
    }

    /** @return iterable<string, array{string, float}> */
    public static function visitsAround24HoursAgo(): iterable
    {
        yield 'a second more than 24 hours' => ['2026-06-14 09:59:59', 0.0];
        yield 'exactly 24 hours' => ['2026-06-14 10:00:00', 50.0];
        yield 'a second less' => ['2026-06-14 10:00:01', 50.0];
    }

    #[DataProvider('visitsAround24HoursAgo')]
    public function test_a_day_without_anybody_falls_back_on_the_last_24_hours(string $lastSeen, float $ratio): void
    {
        $this->memberSeen('last_week', '2026-06-08 10:00:00');
        $this->memberSeen('visitor', $lastSeen);

        $this->assertSame($ratio, $this->metricsAt(self::NOW)->dauMauRatio);
    }

    /** @return iterable<string, array{string, string, float}> */
    public static function registrationsAroundTheDay7DaysAgo(): iterable
    {
        yield 'a second before the day' => [self::NOW, '2026-06-07 23:59:59', 100.0];
        yield 'at the start of the day' => [self::NOW, '2026-06-08 00:00:00', 50.0];
        yield 'in the last second of the day' => [self::NOW, '2026-06-08 23:59:59', 50.0];
        yield 'at the start of the next day' => [self::NOW, '2026-06-09 00:00:00', 100.0];
        yield 'the day is the one of UTC, at its start' => [self::JUST_PAST_MIDNIGHT_IN_PARIS, '2026-06-07 00:00:00', 50.0];
        yield 'the day is the one of UTC, at the start of the next one' => [self::JUST_PAST_MIDNIGHT_IN_PARIS, '2026-06-08 00:00:00', 100.0];
    }

    #[DataProvider('registrationsAroundTheDay7DaysAgo')]
    public function test_the_7_day_retention_counts_the_registrations_of_one_day(string $now, string $registration, float $retention): void
    {
        $day = new \DateTimeImmutable($now)->modify('-7 days noon')->format('Y-m-d H:i:s');
        $this->memberSeen('seen_again', $now, $day);
        $this->memberSeen('never_seen_again', $registration, $registration);

        $this->assertSame($retention, $this->metricsAt($now)->retention7Days);
    }

    /** @return iterable<string, array{string, float}> */
    public static function registrationsAroundTheDay30DaysAgo(): iterable
    {
        yield 'a second before the day' => ['2026-05-15 23:59:59', 100.0];
        yield 'at the start of the day' => ['2026-05-16 00:00:00', 50.0];
        yield 'in the last second of the day' => ['2026-05-16 23:59:59', 50.0];
        yield 'at the start of the next day' => ['2026-05-17 00:00:00', 100.0];
    }

    #[DataProvider('registrationsAroundTheDay30DaysAgo')]
    public function test_the_30_day_retention_counts_the_registrations_of_one_day(string $registration, float $retention): void
    {
        $this->memberSeen('seen_again', self::NOW, '2026-05-16 12:00:00');
        $this->memberSeen('never_seen_again', $registration, $registration);

        $this->assertSame($retention, $this->metricsAt(self::NOW)->retention30Days);
    }

    private function memberSeen(string $username, string $lastSeen, string $registration = '2026-01-01 10:00:00'): void
    {
        UserFactory::new()->create([
            'username' => $username,
            'email' => $username . '@test.com',
            'creationDatetime' => new \DateTimeImmutable($registration),
            'confirmationDatetime' => new \DateTimeImmutable($registration),
            'lastLoginDatetime' => null,
            'lastActivityDatetime' => new \DateTimeImmutable($lastSeen),
        ]);
    }

    private function metricsAt(string $now): GeneralDashboardMetrics
    {
        self::mockTime($now);

        return self::getContainer()->get(GeneralDashboardMetricsProvider::class)->provide(new Get());
    }
}
