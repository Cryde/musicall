<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\BandSpace;

use App\Entity\BandSpace\FinanceEntry;
use App\Enum\BandSpace\FinanceEntryScope;
use App\Repository\BandSpace\BandSpaceFileAttachmentRepository;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Repository\BandSpace\FinanceRecurrenceRepository;
use App\Service\BandSpace\PersonalRecurrenceDeactivator;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileAttachmentFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\BandSpace\FinanceEntryFactory;
use App\Tests\Factory\BandSpace\FinanceRecurrenceFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class PersonalRecurrenceDeactivatorTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    /** @param list<string> $keptDates */
    #[DataProvider('momentsAroundADueDay')]
    public function test_a_departure_drops_the_forecasts_whose_day_has_not_started_in_utc(string $now, array $keptDates): void
    {
        self::mockTime($now);
        $membership = BandSpaceMembershipFactory::createOne();
        $category = FinanceCategoryFactory::createOne(['bandSpace' => $membership->bandSpace]);
        $recurrence = FinanceRecurrenceFactory::createOne(['category' => $category, 'scope' => FinanceEntryScope::Personal]);
        $file = BandSpaceFileFactory::createOne(['bandSpace' => $membership->bandSpace, 'createdBy' => $membership->user]);
        foreach (['2026-06-14', '2026-06-15', '2026-06-16'] as $date) {
            $entry = FinanceEntryFactory::createOne([
                'category' => $category,
                'recurrence' => $recurrence,
                'scope' => FinanceEntryScope::Personal,
                'member' => $membership,
                'date' => new \DateTimeImmutable($date),
            ]);
            BandSpaceFileAttachmentFactory::createOne([
                'bandSpaceFile' => $file,
                'sourceType' => 'finance',
                'sourceId' => (string) $entry->id,
                'attachedBy' => $membership->user,
            ]);
        }

        self::getContainer()->get(PersonalRecurrenceDeactivator::class)->deactivateForMember($membership, $membership->user);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->flush();
        $entityManager->clear();

        $entries = self::getContainer()->get(FinanceEntryRepository::class)->findBy(['recurrence' => $recurrence->id], ['date' => 'ASC']);
        $this->assertSame($keptDates, array_map(static fn (FinanceEntry $entry): string => $entry->date->format('Y-m-d'), $entries));
        $this->assertSame(\count($keptDates), self::getContainer()->get(BandSpaceFileAttachmentRepository::class)->count(['sourceType' => 'finance']));

        $stopped = self::getContainer()->get(FinanceRecurrenceRepository::class)->find($recurrence->id);
        $this->assertFalse($stopped?->isActive);
        $this->assertSame($now, $stopped->updateDatetime?->format('Y-m-d H:i:s'));
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function momentsAroundADueDay(): iterable
    {
        yield 'a second before the 15th' => ['2026-06-14 23:59:59', ['2026-06-14']];
        yield 'exactly at the start of the 15th' => ['2026-06-15 00:00:00', ['2026-06-14', '2026-06-15']];
        yield 'a second into the 15th' => ['2026-06-15 00:00:01', ['2026-06-14', '2026-06-15']];
        yield 'already the 15th in Paris, still the 14th in UTC' => ['2026-06-14 22:30:00', ['2026-06-14']];
    }
}
