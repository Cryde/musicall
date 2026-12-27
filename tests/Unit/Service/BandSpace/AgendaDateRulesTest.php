<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace;

use App\Entity\BandSpace\AgendaEntry;
use App\Entity\BandSpace\AgendaEntryException;
use App\Enum\BandSpace\AgendaRecurrenceFrequency;
use App\Service\BandSpace\AgendaDateRules;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;

class AgendaDateRulesTest extends TestCase
{
    /** Half past midnight in Paris is still the day before in UTC, which is the key everything is stored under. */
    public function test_an_occurrence_is_known_by_its_utc_date(): void
    {
        $this->assertSame('2030-07-14', new AgendaDateRules()->occurrenceDateOf(new \DateTimeImmutable('2030-07-15T00:30:00+02:00')));
    }

    public function test_only_a_day_before_today_is_past(): void
    {
        $rules = new AgendaDateRules();
        $today = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $this->assertTrue($rules->isPast($today->modify('-1 day')->format('Y-m-d')));
        $this->assertFalse($rules->isPast($today->format('Y-m-d')));
        $this->assertFalse($rules->isPast($today->modify('+1 day')->format('Y-m-d')));
    }

    public function test_a_removed_date_of_a_series_is_cancelled_and_the_others_are_not(): void
    {
        $series = $this->entryWithout('2030-07-08', AgendaRecurrenceFrequency::Weekly);

        $this->assertTrue(new AgendaDateRules()->isCancelledOn($series, '2030-07-08'));
        $this->assertFalse(new AgendaDateRules()->isCancelledOn($series, '2030-07-15'));
    }

    /** What a series left behind when it was turned into a one-off does not cancel it. */
    public function test_a_one_off_is_never_cancelled(): void
    {
        $this->assertFalse(new AgendaDateRules()->isCancelledOn($this->entryWithout('2030-07-08', null), '2030-07-08'));
    }

    public function test_a_timed_entry_is_read_in_the_bands_timezone_and_an_all_day_one_in_utc(): void
    {
        $this->assertSame('Europe/Paris', new AgendaDateRules()->timezoneFor(false)->getName());
        $this->assertSame('UTC', new AgendaDateRules()->timezoneFor(true)->getName());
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
