<?php

declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Finance;

use App\Entity\BandSpace\FinanceCategory;
use App\Entity\BandSpace\FinanceEntry;
use App\Entity\BandSpace\FinanceRecurrence;
use App\Entity\User;
use App\Enum\BandSpace\FinanceEntryScope;
use App\Enum\BandSpace\FinanceEntryStatus;
use App\Enum\BandSpace\FinanceEntryType;
use App\Enum\BandSpace\RecurrenceInterval;
use App\Repository\BandSpace\BandSpaceFileAttachmentRepository;
use App\Repository\BandSpace\FinanceEntryRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileAttachmentFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\BandSpace\FinanceEntryFactory;
use App\Tests\Factory\BandSpace\FinanceEntrySplitFactory;
use App\Tests\Factory\BandSpace\FinanceRecurrenceFactory;
use App\Tests\Factory\User\UserFactory;
use App\Validator\BandSpace\PersonalScopeWithoutSplitsValidator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * An edit of a recurrence reaches a forecast until its day starts in UTC. The series below has an occurrence paid on
 * 15 May 2026, and its last one is due on 15 June 2026.
 */
#[ResetDatabase]
class FinanceRecurrenceDueDayTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    private const string DUE_DATE = '2026-06-15';

    /** @return iterable<string, array{string}> */
    public static function momentsBeforeTheDueDay(): iterable
    {
        yield 'a second before it starts' => ['2026-06-14 23:59:59'];
        yield 'already that day in Paris, still the day before in UTC' => ['2026-06-14 22:30:00'];
    }

    /** @return iterable<string, array{string}> */
    public static function momentsOnceTheDueDayStarted(): iterable
    {
        yield 'exactly when it starts' => ['2026-06-15 00:00:00'];
        yield 'a second later' => ['2026-06-15 00:00:01'];
    }

    /** @return iterable<string, array{string, int}> the moment, and how many forecasts an edit still reaches */
    public static function momentsAroundTheDueDay(): iterable
    {
        foreach (self::momentsBeforeTheDueDay() as $moment => [$now]) {
            yield $moment => [$now, 1];
        }
        foreach (self::momentsOnceTheDueDayStarted() as $moment => [$now]) {
            yield $moment => [$now, 0];
        }
    }

    #[DataProvider('momentsAroundTheDueDay')]
    public function test_a_new_amount_reaches_the_forecast_until_its_day_starts(string $now, int $reachedForecasts): void
    {
        [$user, $category, $recurrence] = $this->seedSeries();
        $this->seedForecast($category, $recurrence);

        $this->patchAt($now, $user, $category, $recurrence, ['amount' => 35000]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceRecurrence',
            '@id' => $this->recurrenceIri($category, $recurrence),
            '@type' => 'FinanceRecurrence',
            'id' => $recurrence->id,
            'band_space_id' => $category->bandSpace->id,
            'category_id' => $category->id,
            'category_name' => 'Studio',
            'label' => 'Loyer salle',
            'type' => 'expense',
            'amount' => 35000,
            'scope' => 'band',
            'interval' => 'monthly',
            'start_date' => '2026-05-15T00:00:00+00:00',
            'end_date' => '2026-06-15T00:00:00+00:00',
            'is_active' => true,
            'entry_count' => 2,
            'updated_entry_count' => $reachedForecasts,
            'removed_entry_count' => 0,
            'created_entry_count' => 0,
            'creation_datetime' => '2026-05-01T10:00:00+00:00',
            'update_datetime' => new \DateTimeImmutable($now)->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertSame(
            [['2026-05-15', 30000, null], $reachedForecasts === 1 ? [self::DUE_DATE, 35000, $now] : [self::DUE_DATE, 30000, null]],
            $this->storedEntries($recurrence),
        );
    }

    #[DataProvider('momentsAroundTheDueDay')]
    public function test_a_pause_drops_the_forecast_and_frees_its_file_until_its_day_starts(string $now, int $reachedForecasts): void
    {
        [$user, $category, $recurrence] = $this->seedSeries();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => BandSpaceFileFactory::createOne(['bandSpace' => $category->bandSpace, 'createdBy' => $user]),
            'sourceType' => 'finance',
            'sourceId' => (string) $this->seedForecast($category, $recurrence)->id,
            'attachedBy' => $user,
        ]);

        $this->patchAt($now, $user, $category, $recurrence, ['is_active' => false]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceRecurrence',
            '@id' => $this->recurrenceIri($category, $recurrence),
            '@type' => 'FinanceRecurrence',
            'id' => $recurrence->id,
            'band_space_id' => $category->bandSpace->id,
            'category_id' => $category->id,
            'category_name' => 'Studio',
            'label' => 'Loyer salle',
            'type' => 'expense',
            'amount' => 30000,
            'scope' => 'band',
            'interval' => 'monthly',
            'start_date' => '2026-05-15T00:00:00+00:00',
            'end_date' => '2026-06-15T00:00:00+00:00',
            'is_active' => false,
            'entry_count' => 2 - $reachedForecasts,
            'updated_entry_count' => 0,
            'removed_entry_count' => $reachedForecasts,
            'created_entry_count' => 0,
            'creation_datetime' => '2026-05-01T10:00:00+00:00',
            'update_datetime' => new \DateTimeImmutable($now)->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertCount(2 - $reachedForecasts, $this->storedEntries($recurrence));
        $this->assertSame(
            1 - $reachedForecasts,
            self::getContainer()->get(BandSpaceFileAttachmentRepository::class)->count(['sourceType' => 'finance']),
        );
    }

    #[DataProvider('momentsAroundTheDueDay')]
    public function test_a_restart_plans_the_occurrence_until_its_day_starts(string $now, int $reachedForecasts): void
    {
        [$user, $category, $recurrence] = $this->seedSeries(isActive: false);

        $this->patchAt($now, $user, $category, $recurrence, ['is_active' => true]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceRecurrence',
            '@id' => $this->recurrenceIri($category, $recurrence),
            '@type' => 'FinanceRecurrence',
            'id' => $recurrence->id,
            'band_space_id' => $category->bandSpace->id,
            'category_id' => $category->id,
            'category_name' => 'Studio',
            'label' => 'Loyer salle',
            'type' => 'expense',
            'amount' => 30000,
            'scope' => 'band',
            'interval' => 'monthly',
            'start_date' => '2026-05-15T00:00:00+00:00',
            'end_date' => '2026-06-15T00:00:00+00:00',
            'is_active' => true,
            'entry_count' => 1 + $reachedForecasts,
            'updated_entry_count' => 0,
            'removed_entry_count' => 0,
            'created_entry_count' => $reachedForecasts,
            'creation_datetime' => '2026-05-01T10:00:00+00:00',
            'update_datetime' => new \DateTimeImmutable($now)->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertCount(1 + $reachedForecasts, $this->storedEntries($recurrence));
    }

    #[DataProvider('momentsBeforeTheDueDay')]
    public function test_a_split_forecast_keeps_the_recurrence_a_band_one_before_its_day(string $now): void
    {
        [$user, $category, $recurrence] = $this->seedSeries();
        FinanceEntrySplitFactory::createOne(['entry' => $this->seedForecast($category, $recurrence), 'amount' => 15000]);

        $this->patchAt($now, $user, $category, $recurrence, ['scope' => 'personal']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . PersonalScopeWithoutSplitsValidator::ERROR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'scope',
                    'message' => 'Supprime d\'abord la répartition des échéances de cette récurrence pour la passer en personnelle.',
                    'code' => PersonalScopeWithoutSplitsValidator::ERROR_CODE,
                ],
            ],
            'detail' => 'scope: Supprime d\'abord la répartition des échéances de cette récurrence pour la passer en personnelle.',
            'description' => 'scope: Supprime d\'abord la répartition des échéances de cette récurrence pour la passer en personnelle.',
            'type' => '/validation_errors/' . PersonalScopeWithoutSplitsValidator::ERROR_CODE,
            'title' => 'An error occurred',
        ]);
    }

    #[DataProvider('momentsOnceTheDueDayStarted')]
    public function test_a_split_forecast_no_longer_stops_the_recurrence_from_going_personal_once_its_day_started(string $now): void
    {
        [$user, $category, $recurrence] = $this->seedSeries();
        FinanceEntrySplitFactory::createOne(['entry' => $this->seedForecast($category, $recurrence), 'amount' => 15000]);

        $this->patchAt($now, $user, $category, $recurrence, ['scope' => 'personal']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/FinanceRecurrence',
            '@id' => $this->recurrenceIri($category, $recurrence),
            '@type' => 'FinanceRecurrence',
            'id' => $recurrence->id,
            'band_space_id' => $category->bandSpace->id,
            'category_id' => $category->id,
            'category_name' => 'Studio',
            'label' => 'Loyer salle',
            'type' => 'expense',
            'amount' => 30000,
            'scope' => 'personal',
            'interval' => 'monthly',
            'start_date' => '2026-05-15T00:00:00+00:00',
            'end_date' => '2026-06-15T00:00:00+00:00',
            'is_active' => true,
            'entry_count' => 2,
            'updated_entry_count' => 0,
            'removed_entry_count' => 0,
            'created_entry_count' => 0,
            'creation_datetime' => '2026-05-01T10:00:00+00:00',
            'update_datetime' => new \DateTimeImmutable($now)->format(\DateTimeInterface::ATOM),
        ]);
        $this->assertSame([['2026-05-15', 30000, null], [self::DUE_DATE, 30000, null]], $this->storedEntries($recurrence));
    }

    /** @return array{User, FinanceCategory, FinanceRecurrence} */
    private function seedSeries(bool $isActive = true): array
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::createOne();
        BandSpaceMembershipFactory::createOne(['bandSpace' => $bandSpace, 'user' => $user]);
        $category = FinanceCategoryFactory::createOne(['bandSpace' => $bandSpace, 'name' => 'Studio']);
        $recurrence = FinanceRecurrenceFactory::createOne([
            'category' => $category,
            'label' => 'Loyer salle',
            'type' => FinanceEntryType::Expense,
            'scope' => FinanceEntryScope::Band,
            'interval' => RecurrenceInterval::Monthly,
            'amount' => 30000,
            'startDate' => new \DateTimeImmutable('2026-05-15'),
            'endDate' => new \DateTimeImmutable(self::DUE_DATE),
            'isActive' => $isActive,
            'creationDatetime' => new \DateTimeImmutable('2026-05-01 10:00:00'),
        ]);
        $this->seedEntry($category, $recurrence, '2026-05-15', FinanceEntryStatus::Paid);

        return [$user, $category, $recurrence];
    }

    private function seedForecast(FinanceCategory $category, FinanceRecurrence $recurrence): FinanceEntry
    {
        return $this->seedEntry($category, $recurrence, self::DUE_DATE, FinanceEntryStatus::Planned);
    }

    private function seedEntry(FinanceCategory $category, FinanceRecurrence $recurrence, string $date, FinanceEntryStatus $status): FinanceEntry
    {
        return FinanceEntryFactory::createOne([
            'category' => $category,
            'recurrence' => $recurrence,
            'label' => 'Loyer salle',
            'type' => FinanceEntryType::Expense,
            'status' => $status,
            'amount' => 30000,
            'date' => new \DateTimeImmutable($date),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function patchAt(string $now, User $user, FinanceCategory $category, FinanceRecurrence $recurrence, array $payload): void
    {
        self::mockTime($now);
        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'PATCH',
            $this->recurrenceIri($category, $recurrence),
            $payload,
            ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );
    }

    private function recurrenceIri(FinanceCategory $category, FinanceRecurrence $recurrence): string
    {
        return '/api/band_spaces/' . $category->bandSpace->id . '/finance/recurrences/' . $recurrence->id;
    }

    /** @return list<array{string, ?int, ?string}> date, amount and last update of each entry */
    private function storedEntries(FinanceRecurrence $recurrence): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $entries = self::getContainer()->get(FinanceEntryRepository::class)->findBy(['recurrence' => $recurrence->id], ['date' => 'ASC']);

        return array_map(static fn (FinanceEntry $entry): array => [
            $entry->date->format('Y-m-d'),
            $entry->amount,
            $entry->updateDatetime?->format('Y-m-d H:i:s'),
        ], $entries);
    }
}
