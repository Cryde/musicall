<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace;

use App\Entity\BandSpace\FinanceCategory;
use App\Entity\BandSpace\FinanceEntry;
use App\Entity\BandSpace\FinanceRecurrence;
use App\Enum\BandSpace\FinanceEntryScope;
use App\Enum\BandSpace\FinanceEntryType;
use App\Enum\BandSpace\RecurrenceInterval;
use App\Service\BandSpace\RecurrenceEntryGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RecurrenceEntryGeneratorTest extends TestCase
{
    /** @param list<string> $expectedDates */
    #[DataProvider('occurrenceGrids')]
    public function test_the_entries_step_by_the_interval_up_to_the_end_date(
        RecurrenceInterval $interval,
        string $startDate,
        string $endDate,
        array $expectedDates,
    ): void {
        $recurrence = $this->recurrence($interval, $startDate, $endDate);

        $entries = new RecurrenceEntryGenerator()->generateEntries($recurrence);

        $this->assertSame($expectedDates, $this->datesOf($entries));
        $this->assertSame($startDate, $recurrence->startDate->format('Y-m-d'));
        $this->assertSame($endDate, $recurrence->endDate->format('Y-m-d'));
    }

    /** @return iterable<string, array{RecurrenceInterval, string, string, list<string>}> */
    public static function occurrenceGrids(): iterable
    {
        yield 'weekly, across a year' => [RecurrenceInterval::Weekly, '2026-12-21', '2027-01-08', ['2026-12-21', '2026-12-28', '2027-01-04']];
        yield 'monthly, the end date included' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-04-15', ['2026-01-15', '2026-02-15', '2026-03-15', '2026-04-15']];
        yield 'monthly, a day before the last occurrence' => [RecurrenceInterval::Monthly, '2026-01-15', '2026-04-14', ['2026-01-15', '2026-02-15', '2026-03-15']];
        yield 'quarterly' => [RecurrenceInterval::Quarterly, '2026-01-15', '2026-12-31', ['2026-01-15', '2026-04-15', '2026-07-15', '2026-10-15']];
        yield 'yearly' => [RecurrenceInterval::Yearly, '2026-01-15', '2028-12-31', ['2026-01-15', '2027-01-15', '2028-01-15']];
        // Each step starts from the previous occurrence, so a short month lowers the day of the ones after it.
        yield 'monthly from the 31st' => [RecurrenceInterval::Monthly, '2026-01-31', '2026-04-30', ['2026-01-31', '2026-02-28', '2026-03-28', '2026-04-28']];
        yield 'monthly from the 31st, in a leap year' => [RecurrenceInterval::Monthly, '2028-01-31', '2028-03-31', ['2028-01-31', '2028-02-29', '2028-03-29']];
        yield 'quarterly from the 30th' => [RecurrenceInterval::Quarterly, '2026-11-30', '2027-06-30', ['2026-11-30', '2027-02-28', '2027-05-28']];
        yield 'yearly from 29 February' => [RecurrenceInterval::Yearly, '2028-02-29', '2030-12-31', ['2028-02-29', '2029-02-28', '2030-02-28']];
    }

    /** @param list<string> $expectedDates */
    #[DataProvider('momentsAroundAnOccurrence')]
    public function test_only_the_occurrences_strictly_after_the_moment_are_generated(string $after, array $expectedDates): void
    {
        $recurrence = $this->recurrence(RecurrenceInterval::Monthly, '2026-05-15', '2026-08-15');

        $entries = new RecurrenceEntryGenerator()->generateMissingEntriesAfter($recurrence, null, new \DateTimeImmutable($after), ['2026-07-15']);

        $this->assertSame($expectedDates, $this->datesOf($entries));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function momentsAroundAnOccurrence(): iterable
    {
        yield 'a second before' => ['2026-06-14 23:59:59', ['2026-06-15', '2026-08-15']];
        yield 'exactly at' => ['2026-06-15 00:00:00', ['2026-08-15']];
        yield 'a second after' => ['2026-06-15 00:00:01', ['2026-08-15']];
    }

    private function recurrence(RecurrenceInterval $interval, string $startDate, string $endDate): FinanceRecurrence
    {
        $recurrence = new FinanceRecurrence();
        $recurrence->category = new FinanceCategory();
        $recurrence->label = 'Loyer salle';
        $recurrence->type = FinanceEntryType::Expense;
        $recurrence->amount = 30000;
        $recurrence->scope = FinanceEntryScope::Band;
        $recurrence->interval = $interval;
        $recurrence->startDate = new \DateTimeImmutable($startDate);
        $recurrence->endDate = new \DateTimeImmutable($endDate);

        return $recurrence;
    }

    /**
     * @param FinanceEntry[] $entries
     * @return list<string>
     */
    private function datesOf(array $entries): array
    {
        return array_values(array_map(static fn (FinanceEntry $entry): string => $entry->date->format('Y-m-d'), $entries));
    }
}
