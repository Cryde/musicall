<?php declare(strict_types=1);

namespace App\Tests\Integration\Repository\BandSpace;

use App\Entity\BandSpace\FinanceEntry;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\BandSpace\FinanceEntryFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class FinanceEntryRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    /** @param list<string> $expectedDates */
    #[DataProvider('momentsAroundADueDay')]
    public function test_an_entry_stops_being_upcoming_once_its_day_has_started_in_utc(string $now, array $expectedDates): void
    {
        self::mockTime($now);

        $this->assertSame($expectedDates, $this->upcomingDates(['2026-06-14', '2026-06-15', '2026-06-16']));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function momentsAroundADueDay(): iterable
    {
        yield 'a second before the 15th' => ['2026-06-14 23:59:59', ['2026-06-15', '2026-06-16']];
        yield 'exactly at the start of the 15th' => ['2026-06-15 00:00:00', ['2026-06-15', '2026-06-16']];
        yield 'a second into the 15th' => ['2026-06-15 00:00:01', ['2026-06-16']];
        yield 'already the 15th in Paris, still the 14th in UTC' => ['2026-06-14 22:30:00', ['2026-06-15', '2026-06-16']];
    }

    public function test_a_period_starting_later_moves_the_first_upcoming_entry(): void
    {
        self::mockTime('2026-06-10 10:00:00');

        $this->assertSame(['2026-06-15', '2026-06-20'], $this->upcomingDates(['2026-06-05', '2026-06-11', '2026-06-15', '2026-06-20'], from: '2026-06-15'));
    }

    public function test_a_period_already_started_brings_back_no_past_entry(): void
    {
        self::mockTime('2026-06-10 10:00:00');

        $this->assertSame(['2026-06-11', '2026-06-15'], $this->upcomingDates(['2026-06-05', '2026-06-11', '2026-06-15'], from: '2026-06-01'));
    }

    /**
     * @param list<string> $entryDates
     * @return list<string>
     */
    private function upcomingDates(array $entryDates, ?string $from = null): array
    {
        $membership = BandSpaceMembershipFactory::createOne();
        $category = FinanceCategoryFactory::createOne(['bandSpace' => $membership->bandSpace]);
        foreach ($entryDates as $date) {
            FinanceEntryFactory::createOne(['category' => $category, 'date' => new \DateTimeImmutable($date)]);
        }

        $entries = self::getContainer()->get(FinanceEntryRepository::class)->getUpcomingByBandSpace(
            $membership->bandSpace,
            $membership,
            $from === null ? null : new \DateTimeImmutable($from),
        );

        return array_map(static fn (FinanceEntry $entry): string => $entry->date->format('Y-m-d'), $entries);
    }
}
