<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\AgendaEntryException;
use App\Enum\BandSpace\AgendaRecurrenceFrequency;
use App\Service\BandSpace\AgendaDateRules;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

class AgendaDateRulesTest extends TestCase
{
    /** Half past midnight in Paris is still the day before in UTC, which is the key everything is stored under. */
    public function test_an_occurrence_is_known_by_its_utc_date(): void
    {
        $this->assertSame('2030-07-14', $this->rules()->occurrenceDateOf(new \DateTimeImmutable('2030-07-15T00:30:00+02:00')));
    }

    /** The current time as Paris reads it: the day it is compared on is the one it is in UTC. */
    #[DataProvider('currentTimes')]
    public function test_only_a_day_before_the_utc_today_is_past(string $nowInParis, string $yesterday, string $today, string $tomorrow): void
    {
        $rules = $this->rules(new MockClock($nowInParis, 'Europe/Paris'));

        $this->assertTrue($rules->isPast($yesterday));
        $this->assertFalse($rules->isPast($today));
        $this->assertFalse($rules->isPast($tomorrow));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function currentTimes(): iterable
    {
        yield 'just after midnight in Paris, still the day before in UTC' => ['2026-06-15 00:30:00', '2026-06-13', '2026-06-14', '2026-06-15'];
        yield 'last second of the UTC day' => ['2026-06-15 01:59:59', '2026-06-13', '2026-06-14', '2026-06-15'];
        yield 'first second of the UTC day' => ['2026-06-15 02:00:00', '2026-06-14', '2026-06-15', '2026-06-16'];
    }

    public function test_a_removed_date_of_a_series_is_cancelled_and_the_others_are_not(): void
    {
        $series = $this->entryWithout('2030-07-08', AgendaRecurrenceFrequency::Weekly);

        $this->assertTrue($this->rules()->isCancelledOn($series, '2030-07-08'));
        $this->assertFalse($this->rules()->isCancelledOn($series, '2030-07-15'));
    }

    /** What a series left behind when it was turned into a one-off does not cancel it. */
    public function test_a_one_off_is_never_cancelled(): void
    {
        $this->assertFalse($this->rules()->isCancelledOn($this->entryWithout('2030-07-08', null), '2030-07-08'));
    }

    public function test_a_timed_entry_is_read_in_the_bands_timezone_and_an_all_day_one_in_utc(): void
    {
        $this->assertSame('Europe/Paris', $this->rules()->timezoneFor(false)->getName());
        $this->assertSame('UTC', $this->rules()->timezoneFor(true)->getName());
    }

    private function rules(MockClock $clock = new MockClock('2026-06-15 10:00:00')): AgendaDateRules
    {
        return new AgendaDateRules($clock);
    }

    private function entryWithout(string $removedDate, ?AgendaRecurrenceFrequency $frequency): AgendaEntry
    {
        $exception = new AgendaEntryException();
        $exception->occurrenceDate = new \DateTimeImmutable($removedDate);
        $entry = new AgendaEntry();
        $entry->recurrenceFrequency = $frequency;
        $entry->exceptions = new ArrayCollection([$exception]);

        return $entry;
    }
}
