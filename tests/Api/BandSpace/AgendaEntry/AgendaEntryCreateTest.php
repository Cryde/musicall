<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\AgendaEntry;

use App\Enum\BandSpace\BandSpaceModule;
use App\Repository\BandSpace\AgendaEntryRepository;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\User\UserFactory;
use App\Validator\BandSpace\Agenda\ValidRecurrence;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\Date;
use Symfony\Component\Validator\Constraints\Type;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class AgendaEntryCreateTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_create_agenda_entry_minimal(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Répétition générale',
                'eventDatetime' => '2026-06-15T20:00:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $this->assertCount(1, $entries);

        $entry = $entries[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Répétition générale',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-06-15T20:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);

        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findForResource($bandSpace, BandSpaceModule::Agenda, $entry->id);
        $this->assertCount(1, $activities);
        $this->assertSame('entry_created', $activities[0]->type);
        $this->assertSame(['title' => 'Répétition générale'], $activities[0]->payload);
        $this->assertSame($user->id, $activities[0]->actor?->id);
    }

    public function test_create_agenda_entry_without_asking_availability(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Sortie de l\'album',
                'eventDatetime' => '2026-06-15T20:00:00+00:00',
                'askAvailability' => false,
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $entry = self::getContainer()->get(AgendaEntryRepository::class)->findByBandSpace($bandSpace)[0];
        $this->assertFalse($entry->askAvailability);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Sortie de l\'album',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-06-15T20:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => false,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_agenda_entry_with_all_fields(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Concert au Zenith',
                'description' => 'Apporter le matériel à 18h',
                'location' => 'Zenith de Paris',
                'eventDatetime' => '2026-07-20T21:30:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $entry = $entries[0];

        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Concert au Zenith',
            'description' => 'Apporter le matériel à 18h',
            'location' => 'Zenith de Paris',
            'event_datetime' => '2026-07-20T21:30:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_agenda_entry_with_end_datetime(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Concert',
                'eventDatetime' => '2026-07-20T20:00:00+00:00',
                'endDatetime' => '2026-07-20T23:00:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $entry = $entries[0];

        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Concert',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-07-20T20:00:00+00:00',
            'end_datetime' => '2026-07-20T23:00:00+00:00',
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_agenda_entry_rejects_end_before_start(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Concert',
                'eventDatetime' => '2026-07-20T20:00:00+00:00',
                'endDatetime' => '2026-07-20T19:00:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/778b7ae0-84d3-481a-9dec-35fdb64b1d78',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'end_datetime',
                    'message' => 'La fin doit être postérieure au début',
                    'code' => '778b7ae0-84d3-481a-9dec-35fdb64b1d78',
                ],
            ],
            'detail' => 'end_datetime: La fin doit être postérieure au début',
            'type' => '/validation_errors/778b7ae0-84d3-481a-9dec-35fdb64b1d78',
            'title' => 'An error occurred',
            '@context' => '/api/contexts/ConstraintViolation',
            'description' => 'end_datetime: La fin doit être postérieure au début',
        ]);
    }

    /** The two are compared as instants: as text, 10:00Z sorts after 09:00-05:00 and is four hours before it. */
    public function test_create_agenda_entry_rejects_an_end_before_the_start_across_two_offsets(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Concert',
                'eventDatetime' => '2026-08-25T09:00:00-05:00',
                'endDatetime' => '2026-08-25T10:00:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/778b7ae0-84d3-481a-9dec-35fdb64b1d78',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'end_datetime',
                    'message' => 'La fin doit être postérieure au début',
                    'code' => '778b7ae0-84d3-481a-9dec-35fdb64b1d78',
                ],
            ],
            'detail' => 'end_datetime: La fin doit être postérieure au début',
            'type' => '/validation_errors/778b7ae0-84d3-481a-9dec-35fdb64b1d78',
            'title' => 'An error occurred',
            '@context' => '/api/contexts/ConstraintViolation',
            'description' => 'end_datetime: La fin doit être postérieure au début',
        ]);

        $this->assertCount(0, self::getContainer()->get(AgendaEntryRepository::class)->findByBandSpace($bandSpace));
    }

    public function test_create_agenda_entry_all_day_single_day(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Off',
                'eventDatetime' => '2026-08-15',
                'isAllDay' => true,
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $entry = $entries[0];

        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Off',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-08-15T00:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => true,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_agenda_entry_all_day_multi_day_normalizes_time(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Hellfest',
                'eventDatetime' => '2026-06-19T15:30:00+02:00',
                'endDatetime' => '2026-06-21T18:00:00+02:00',
                'isAllDay' => true,
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $entry = $entries[0];

        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Hellfest',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-06-19T00:00:00+00:00',
            'end_datetime' => '2026-06-21T00:00:00+00:00',
            'is_all_day' => true,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * The column is Doctrine's `datetime`, which keeps the wall clock and drops the timezone, so an
     * offset the caller sends has to be converted on the way in. It used to be ignored: 20:00+02:00 was
     * stored as 20:00 and read back as 20:00Z, two hours after the instant that was asked for.
     *
     * The SPA has always sent UTC (`Date.toISOString()`), which is why nothing noticed. Anything else
     * talking to the API sends a local offset, which is the normal thing to do, and #779's iCal feed
     * will carry timezone-qualified datetimes by definition.
     */
    public function test_create_agenda_entry_converts_a_non_utc_offset_to_the_same_instant(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Répétition hebdo',
                'eventDatetime' => '2026-08-25T20:00:00+02:00',
                'endDatetime' => '2026-08-25T23:00:00+02:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $this->assertCount(1, $entries);

        $entry = $entries[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Répétition hebdo',
            'description' => null,
            'location' => null,
            // 20:00+02:00 is 18:00Z. Before the fix this read back as 20:00+00:00.
            'event_datetime' => '2026-08-25T18:00:00+00:00',
            'end_datetime' => '2026-08-25T21:00:00+00:00',
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    /**
     * An all day entry is a date, not an instant, so the offset is dropped rather than applied: the day
     * is the one the caller wrote. Converting first would move midnight on the 25th in Brussels to the
     * 24th at 22:00 UTC and file the entry under the wrong day.
     */
    public function test_create_all_day_entry_keeps_the_day_the_caller_wrote(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Festival',
                'eventDatetime' => '2026-08-25T00:00:00+02:00',
                'isAllDay' => true,
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entries = $repo->findByBandSpace($bandSpace);
        $this->assertCount(1, $entries);

        $entry = $entries[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Festival',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-08-25T00:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => true,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_agenda_entry_validation_empty_title(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => '',
                'eventDatetime' => '2026-06-15T20:00:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_create_agenda_entry_validation_missing_event_datetime(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            ['title' => 'Sans date'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_a_malformed_event_datetime_names_the_field_rather_than_returning_a_bare_400(): void
    {
        // The reason collect_denormalization_errors is on globally. Without it the serializer's
        // refusal escapes as a 400 whose only content is "Failed to parse time string (not-a-date)
        // at position 0 (n)", with no violations array: AgendaEntryDrawer falls through to `detail`
        // and shows that sentence as a form level error with no input highlighted.
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Répétition',
                'eventDatetime' => 'not-a-date',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Type::INVALID_TYPE_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'event_datetime',
                    'message' => 'Cette valeur doit être de type string.',
                    'code' => Type::INVALID_TYPE_ERROR,
                ],
            ],
            'detail' => 'event_datetime: Cette valeur doit être de type string.',
            'type' => '/validation_errors/' . Type::INVALID_TYPE_ERROR,
            'title' => 'An error occurred',
            'description' => 'event_datetime: Cette valeur doit être de type string.',
        ]);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $this->assertCount(0, $repo->findByBandSpace($bandSpace));
    }

    public function test_a_null_byte_in_the_event_datetime_is_refused_rather_than_crashing(): void
    {
        // #934's repro. DateTimeNormalizer parses through createFromFormat, because its own default
        // format is RFC3339 and that path is taken even though this property declares no format.
        // createFromFormat raises a ValueError on a null byte instead of returning false, and the
        // normalizer only guards itself with catch (\Exception), so it escaped as a 500 with a
        // request.CRITICAL log line. NullByteSafeDateTimeNormalizer refuses the value first.
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Probe',
                'eventDatetime' => "2026-06-15T20:00:00+00:00\0",
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Type::INVALID_TYPE_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'event_datetime',
                    'message' => 'Cette valeur doit être de type string.',
                    'code' => Type::INVALID_TYPE_ERROR,
                    'hint' => 'The data contains a null byte.',
                ],
            ],
            'detail' => 'event_datetime: Cette valeur doit être de type string.',
            'type' => '/validation_errors/' . Type::INVALID_TYPE_ERROR,
            'title' => 'An error occurred',
            'description' => 'event_datetime: Cette valeur doit être de type string.',
        ]);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $this->assertCount(0, $repo->findByBandSpace($bandSpace));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function yearsItsColumnDoesNotHold(): iterable
    {
        yield 'the start' => [['eventDatetime' => '+020226-12-24T19:00:00.000Z'], 'event_datetime'];
        yield 'the start of an all day entry' => [['eventDatetime' => '+020226-12-24T00:00:00+01:00', 'isAllDay' => true], 'event_datetime'];
        yield 'the start of a series' => [
            ['eventDatetime' => '+020226-12-24T19:00:00.000Z', 'recurrenceFrequency' => 'weekly', 'recurrenceUntilDate' => '2026-12-31'],
            'event_datetime',
        ];
        yield 'the start, after the end' => [
            ['eventDatetime' => '+010000-01-01T20:00:00Z', 'endDatetime' => '2026-12-24T21:00:00Z'],
            'event_datetime',
        ];
        yield 'year 0' => [['eventDatetime' => '0000-12-24T19:00:00Z'], 'event_datetime'];
        yield 'a series from year 0' => [
            ['eventDatetime' => '0000-12-24T19:00:00Z', 'recurrenceFrequency' => 'daily', 'recurrenceUntilDate' => '2026-12-31'],
            'event_datetime',
        ];
        yield 'before year 0' => [['eventDatetime' => '-000001-12-24T19:00:00Z'], 'event_datetime'];
        yield 'the year 10000 once in UTC' => [['eventDatetime' => '9999-12-31T23:30:00-05:00'], 'event_datetime'];
        yield 'an all day entry on the first day of the year 10000' => [['eventDatetime' => '+010000-01-01T00:00:00+14:00', 'isAllDay' => true], 'event_datetime'];
        yield 'the end' => [['eventDatetime' => '2026-12-24T19:00:00Z', 'endDatetime' => '+020226-12-24T21:00:00.000Z'], 'end_datetime'];
    }

    /** @param array<string, mixed> $fields */
    #[DataProvider('yearsItsColumnDoesNotHold')]
    public function test_create_refuses_a_year_its_column_does_not_hold(array $fields, string $refusedField): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            ['title' => 'Répétition générale', ...$fields],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_3546ec8a-26ac-47e7-9b09-a12e7ed0d4eb',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => $refusedField,
                    'message' => 'L\'année doit être comprise entre 1 et 9999',
                    'code' => 'music_all_3546ec8a-26ac-47e7-9b09-a12e7ed0d4eb',
                ],
            ],
            'detail' => $refusedField . ': L\'année doit être comprise entre 1 et 9999',
            'description' => $refusedField . ': L\'année doit être comprise entre 1 et 9999',
            'type' => '/validation_errors/music_all_3546ec8a-26ac-47e7-9b09-a12e7ed0d4eb',
            'title' => 'An error occurred',
        ]);
        $this->assertSame([], self::getContainer()->get(AgendaEntryRepository::class)->findByBandSpace($bandSpace));
    }

    public function test_create_accepts_the_last_day_its_column_holds(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            ['title' => 'Le dernier concert', 'eventDatetime' => '9999-12-31T20:00:00Z', 'endDatetime' => '9999-12-31T23:59:59Z'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $entry = self::getContainer()->get(AgendaEntryRepository::class)->findByBandSpace($bandSpace)[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Le dernier concert',
            'description' => null,
            'location' => null,
            'event_datetime' => '9999-12-31T20:00:00+00:00',
            'end_datetime' => '9999-12-31T23:59:59+00:00',
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => null,
            'recurrence_until_date' => null,
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_weekly_recurrence(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Répétition hebdo',
                'eventDatetime' => '2026-01-04T18:00:00+00:00',
                'recurrenceFrequency' => 'weekly',
                'recurrenceUntilDate' => '2026-06-30',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entry = $repo->findByBandSpace($bandSpace)[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Répétition hebdo',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-01-04T18:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => 'weekly',
            'recurrence_until_date' => '2026-06-30',
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_monthly_by_weekday_recurrence(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Réunion mensuelle',
                'eventDatetime' => '2026-01-05T19:00:00+00:00', // first Monday of Jan 2026
                'recurrenceFrequency' => 'monthly',
                'recurrenceMonthlyMode' => 'by_weekday',
                'recurrenceUntilDate' => '2026-12-31',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entry = $repo->findByBandSpace($bandSpace)[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Réunion mensuelle',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-01-05T19:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => false,
            'ask_availability' => true,
            'recurrence_frequency' => 'monthly',
            'recurrence_until_date' => '2026-12-31',
            'recurrence_monthly_mode' => 'by_weekday',
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_yearly_recurrence_for_birthday(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Anniversaire batteur',
                'eventDatetime' => '2026-08-15T00:00:00+00:00',
                'isAllDay' => true,
                'recurrenceFrequency' => 'yearly',
                'recurrenceUntilDate' => '2030-12-31',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $entry = $repo->findByBandSpace($bandSpace)[0];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/AgendaEntry',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/agenda-entries/' . $entry->id,
            '@type' => 'AgendaEntry',
            'id' => $entry->id,
            'band_space_id' => $bandSpace->id,
            'title' => 'Anniversaire batteur',
            'description' => null,
            'location' => null,
            'event_datetime' => '2026-08-15T00:00:00+00:00',
            'end_datetime' => null,
            'is_all_day' => true,
            'ask_availability' => true,
            'recurrence_frequency' => 'yearly',
            'recurrence_until_date' => '2030-12-31',
            'recurrence_monthly_mode' => null,
            'creator_id' => $user->id,
            'creator_username' => $user->username,
            'creator_display_name' => $user->username,
            'creation_datetime' => $entry->creationDatetime->format(\DateTimeInterface::ATOM),
        ]);
    }

    public function test_create_recurrence_rejects_missing_until(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Sans fin',
                'eventDatetime' => '2026-01-04T18:00:00+00:00',
                'recurrenceFrequency' => 'weekly',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidRecurrence::MISSING_UNTIL_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_until_date',
                    'message' => 'Indique une date de fin de récurrence.',
                    'code' => ValidRecurrence::MISSING_UNTIL_CODE,
                ],
            ],
            'detail' => 'recurrence_until_date: Indique une date de fin de récurrence.',
            'type' => '/validation_errors/' . ValidRecurrence::MISSING_UNTIL_CODE,
            'title' => 'An error occurred',
            'description' => 'recurrence_until_date: Indique une date de fin de récurrence.',
        ]);
    }

    public function test_create_recurrence_without_an_event_datetime_names_the_missing_date(): void
    {
        $member = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::createOne();
        BandSpaceMembershipFactory::createOne(['bandSpace' => $bandSpace, 'user' => $member]);

        $this->client->loginUser($member);
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $bandSpace->id . '/agenda-entries', [
            'title' => 'Répétition',
            'recurrence_frequency' => 'weekly',
            'recurrence_until_date' => '2027-01-31',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'event_datetime',
                    'message' => 'Indique une date et heure',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
            'detail' => 'event_datetime: Indique une date et heure',
            'description' => 'event_datetime: Indique une date et heure',
            'type' => '/validation_errors/c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'title' => 'An error occurred',
        ]);
    }

    public function test_create_recurrence_rejects_monthly_without_mode(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Mensuel mais sans mode',
                'eventDatetime' => '2026-01-15T18:00:00+00:00',
                'recurrenceFrequency' => 'monthly',
                'recurrenceUntilDate' => '2026-12-31',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidRecurrence::MISSING_MONTHLY_MODE_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_monthly_mode',
                    'message' => 'Précise le mode de récurrence mensuelle (par date ou par jour de la semaine).',
                    'code' => ValidRecurrence::MISSING_MONTHLY_MODE_CODE,
                ],
            ],
            'detail' => 'recurrence_monthly_mode: Précise le mode de récurrence mensuelle (par date ou par jour de la semaine).',
            'type' => '/validation_errors/' . ValidRecurrence::MISSING_MONTHLY_MODE_CODE,
            'title' => 'An error occurred',
            'description' => 'recurrence_monthly_mode: Précise le mode de récurrence mensuelle (par date ou par jour de la semaine).',
        ]);
    }

    public function test_create_recurrence_rejects_until_before_event(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Récurrence dans le passé',
                'eventDatetime' => '2026-06-15T18:00:00+00:00',
                'recurrenceFrequency' => 'weekly',
                'recurrenceUntilDate' => '2026-03-01',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidRecurrence::UNTIL_BEFORE_EVENT_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_until_date',
                    'message' => 'La date de fin de récurrence doit être postérieure ou égale au premier événement.',
                    'code' => ValidRecurrence::UNTIL_BEFORE_EVENT_CODE,
                ],
            ],
            'detail' => 'recurrence_until_date: La date de fin de récurrence doit être postérieure ou égale au premier événement.',
            'type' => '/validation_errors/' . ValidRecurrence::UNTIL_BEFORE_EVENT_CODE,
            'title' => 'An error occurred',
            'description' => 'recurrence_until_date: La date de fin de récurrence doit être postérieure ou égale au premier événement.',
        ]);
    }

    public function test_create_recurrence_rejects_until_beyond_5_years(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Trop loin',
                'eventDatetime' => '2026-01-04T18:00:00+00:00',
                'recurrenceFrequency' => 'weekly',
                'recurrenceUntilDate' => '2031-01-05',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidRecurrence::UNTIL_TOO_FAR_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_until_date',
                    'message' => 'La date de fin de récurrence ne peut pas dépasser 5 ans après le premier événement.',
                    'code' => ValidRecurrence::UNTIL_TOO_FAR_CODE,
                ],
            ],
            'detail' => 'recurrence_until_date: La date de fin de récurrence ne peut pas dépasser 5 ans après le premier événement.',
            'type' => '/validation_errors/' . ValidRecurrence::UNTIL_TOO_FAR_CODE,
            'title' => 'An error occurred',
            'description' => 'recurrence_until_date: La date de fin de récurrence ne peut pas dépasser 5 ans après le premier événement.',
        ]);
    }

    public function test_create_recurrence_rejects_invalid_frequency(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Bad frequency',
                'eventDatetime' => '2026-01-04T18:00:00+00:00',
                'recurrenceFrequency' => 'hourly',
                'recurrenceUntilDate' => '2026-12-31',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidRecurrence::INVALID_FREQUENCY_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_frequency',
                    'message' => 'Fréquence de récurrence invalide.',
                    'code' => ValidRecurrence::INVALID_FREQUENCY_CODE,
                ],
            ],
            'detail' => 'recurrence_frequency: Fréquence de récurrence invalide.',
            'type' => '/validation_errors/' . ValidRecurrence::INVALID_FREQUENCY_CODE,
            'title' => 'An error occurred',
            'description' => 'recurrence_frequency: Fréquence de récurrence invalide.',
        ]);
    }

    public function test_create_recurrence_rejects_invalid_until_format(): void
    {
        // Assert\Date on the property owns this now, not ValidRecurrence: one mistake, one violation,
        // and the horizon gets the calendar check the rest of the date-only fields have.

        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Bad until',
                'eventDatetime' => '2026-01-04T18:00:00+00:00',
                'recurrenceFrequency' => 'weekly',
                'recurrenceUntilDate' => 'not-a-date',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Date::INVALID_FORMAT_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_until_date',
                    'message' => 'Le format de la date est invalide (attendu : AAAA-MM-JJ)',
                    'code' => Date::INVALID_FORMAT_ERROR,
                ],
            ],
            'detail' => 'recurrence_until_date: Le format de la date est invalide (attendu : AAAA-MM-JJ)',
            'type' => '/validation_errors/' . Date::INVALID_FORMAT_ERROR,
            'title' => 'An error occurred',
            'description' => 'recurrence_until_date: Le format de la date est invalide (attendu : AAAA-MM-JJ)',
        ]);
    }

    public function test_create_recurrence_rejects_an_impossible_calendar_day_as_the_horizon(): void
    {
        // The horizon used to be parsed by the same loose constructor that silently turned an
        // absence's 31 February into 3 March, so a series could be given a day that does not exist
        // and quietly get a different one. Assert\Date's checkdate is what refuses it, and
        // CalendarDay::parse's round trip is what stops ValidRecurrence adding a second violation
        // about the horizon it would otherwise have read as 3 March.
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Impossible horizon',
                'eventDatetime' => '2026-01-04T18:00:00+00:00',
                'recurrenceFrequency' => 'weekly',
                'recurrenceUntilDate' => '2026-02-31',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Date::INVALID_DATE_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_until_date',
                    'message' => 'Le format de la date est invalide (attendu : AAAA-MM-JJ)',
                    'code' => Date::INVALID_DATE_ERROR,
                ],
            ],
            'detail' => 'recurrence_until_date: Le format de la date est invalide (attendu : AAAA-MM-JJ)',
            'type' => '/validation_errors/' . Date::INVALID_DATE_ERROR,
            'title' => 'An error occurred',
            'description' => 'recurrence_until_date: Le format de la date est invalide (attendu : AAAA-MM-JJ)',
        ]);

        $repo = self::getContainer()->get(AgendaEntryRepository::class);
        $this->assertCount(0, $repo->findByBandSpace($bandSpace));
    }

    public function test_create_recurrence_rejects_invalid_monthly_mode(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Bad monthly mode',
                'eventDatetime' => '2026-01-15T18:00:00+00:00',
                'recurrenceFrequency' => 'monthly',
                'recurrenceMonthlyMode' => 'every_other_tuesday',
                'recurrenceUntilDate' => '2026-12-31',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . ValidRecurrence::INVALID_MONTHLY_MODE_CODE,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'recurrence_monthly_mode',
                    'message' => 'Mode de récurrence mensuelle invalide.',
                    'code' => ValidRecurrence::INVALID_MONTHLY_MODE_CODE,
                ],
            ],
            'detail' => 'recurrence_monthly_mode: Mode de récurrence mensuelle invalide.',
            'type' => '/validation_errors/' . ValidRecurrence::INVALID_MONTHLY_MODE_CODE,
            'title' => 'An error occurred',
            'description' => 'recurrence_monthly_mode: Mode de récurrence mensuelle invalide.',
        ]);
    }

    public function test_create_agenda_entry_not_member(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create();
        $otherUser = UserFactory::new()->create(['username' => 'other_user', 'email' => 'other@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner])->create();

        $this->client->loginUser($otherUser);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/agenda-entries',
            [
                'title' => 'Forbidden',
                'eventDatetime' => '2026-06-15T20:00:00+00:00',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
