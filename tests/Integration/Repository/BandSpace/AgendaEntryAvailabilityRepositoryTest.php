<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository\BandSpace;

use App\Entity\BandSpace\AgendaEntryAvailability;
use App\Enum\BandSpace\AvailabilityAnswer;
use App\Repository\BandSpace\AgendaEntryAvailabilityRepository;
use App\Tests\Factory\BandSpace\AgendaEntryAvailabilityFactory;
use App\Tests\Factory\BandSpace\AgendaEntryFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class AgendaEntryAvailabilityRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    /** The current time as Paris reads it: the day the answers are compared on is the one it is in UTC. */
    #[DataProvider('currentTimes')]
    public function test_the_answers_from_the_utc_today_on_are_deleted_and_the_past_ones_kept(
        string $nowInParis,
        string $yesterday,
        string $today,
        string $tomorrow,
    ): void {
        self::mockTime(new DateTimeImmutable($nowInParis, new DateTimeZone('Europe/Paris')));
        $entry = AgendaEntryFactory::createOne();
        $membership = BandSpaceMembershipFactory::createOne();
        foreach ([$yesterday, $today, $tomorrow] as $day) {
            AgendaEntryAvailabilityFactory::createOne([
                'agendaEntry' => $entry,
                'membership' => $membership,
                'occurrenceDate' => new DateTimeImmutable($day),
            ]);
        }

        $this->repository()->deleteUpcomingByEntry($entry);

        $this->assertSame([$yesterday], array_map(
            static fn (AgendaEntryAvailability $answer): string => $answer->occurrenceDate->format('Y-m-d'),
            $this->repository()->findBy(['agendaEntry' => $entry]),
        ));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function currentTimes(): iterable
    {
        yield 'just after midnight in Paris, still the day before in UTC' => ['2026-06-15 00:30:00', '2026-06-13', '2026-06-14', '2026-06-15'];
        yield 'last second of the UTC day' => ['2026-06-15 01:59:59', '2026-06-13', '2026-06-14', '2026-06-15'];
        yield 'first second of the UTC day' => ['2026-06-15 02:00:00', '2026-06-14', '2026-06-15', '2026-06-16'];
    }

    public function test_an_answer_is_stamped_with_the_current_time(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $entry = AgendaEntryFactory::createOne();
        $occurrenceDate = new DateTimeImmutable('2026-06-20');

        $this->repository()->upsert($entry, $occurrenceDate, BandSpaceMembershipFactory::createOne(), AvailabilityAnswer::Yes);

        $this->assertSame(['2026-06-15 10:00:00'], array_map(
            static fn (AgendaEntryAvailability $answer): string => $answer->answeredAt->format('Y-m-d H:i:s'),
            $this->repository()->findForOccurrence($entry, $occurrenceDate),
        ));
    }

    private function repository(): AgendaEntryAvailabilityRepository
    {
        return self::getContainer()->get(AgendaEntryAvailabilityRepository::class);
    }
}
