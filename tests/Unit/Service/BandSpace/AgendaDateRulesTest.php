<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace;

use App\Date\AgendaSlot;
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

    /** @return iterable<string, array{string, string, bool, bool}> now in Paris, the slot's start, all day, whether it has passed */
    public static function slots(): iterable
    {
        yield 'a minute before it begins' => ['2027-01-08 18:59:00', '2027-01-08T19:00:00+01:00', false, false];
        yield 'as it begins' => ['2027-01-08 19:00:00', '2027-01-08T19:00:00+01:00', false, false];
        yield 'a minute after' => ['2027-01-08 19:01:00', '2027-01-08T19:00:00+01:00', false, true];
        yield 'a whole day until its last minute in Paris' => ['2027-01-08 23:59:00', '2027-01-08', true, false];
        yield 'a whole day once Paris is on the next, still the same in UTC' => ['2027-01-09 00:30:00', '2027-01-08', true, true];
        yield 'a summer day too' => ['2027-07-09 01:30:00', '2027-07-08', true, true];
    }

    #[DataProvider('slots')]
    public function test_a_slot_has_passed_once_begun_or_once_its_day_is_over(string $nowInParis, string $start, bool $isAllDay, bool $expected): void
    {
        $slot = new AgendaSlot(new \DateTimeImmutable($start), null, $isAllDay);

        $this->assertSame($expected, $this->rules(new MockClock($nowInParis, 'Europe/Paris'))->hasPassed($slot));
    }

    public function test_the_day_of_a_late_evening_is_the_one_the_band_reads(): void
    {
        $this->assertSame('2027-07-15', $this->rules()->dayOf(new \DateTimeImmutable('2027-07-14T22:30:00Z'), false));
        $this->assertSame('2027-07-14', $this->rules()->dayOf(new \DateTimeImmutable('2027-07-14T00:00:00Z'), true));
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
