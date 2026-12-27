<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\Absence;

use App\Entity\BandSpace\MemberAbsence;
use App\Enum\BandSpace\Role;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\MemberAbsenceFactory;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\Date;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class MemberAbsenceGetCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_a_member_sees_every_member_absence_in_the_window(): void
    {
        // Shared visibility is the whole point of the feature: a band that hides availability from
        // itself gains nothing, so a plain member reads the other members' rows too.
        $user = UserFactory::new()->asBaseUser()->create();
        $bandMate = UserFactory::new()->create(['username' => 'band_mate', 'email' => 'band_mate@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $bandMateMembership = BandSpaceMembershipFactory::new([
            'bandSpace' => $bandSpace,
            'user' => $bandMate,
            'stageName' => 'Jo la Basse',
        ])->create();

        $mine = MemberAbsenceFactory::new([
            'member' => $membership,
            'startDate' => new DateTimeImmutable('2026-06-10'),
            'endDate' => new DateTimeImmutable('2026-06-12'),
            'reason' => 'Vacances',
        ])->create();
        $theirs = MemberAbsenceFactory::new([
            'member' => $bandMateMembership,
            'startDate' => new DateTimeImmutable('2026-06-20'),
            'endDate' => new DateTimeImmutable('2026-06-20'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/MemberAbsence',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $mine->id,
                    '@type' => 'MemberAbsence',
                    'id' => $mine->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $membership->id,
                    'display_name' => $user->username,
                    'profile_picture_url' => null,
                    'start_date' => '2026-06-10',
                    'end_date' => '2026-06-12',
                    'reason' => 'Vacances',
                    'can_manage' => true,
                    'creation_datetime' => $mine->creationDatetime->format(\DateTimeInterface::ATOM),
                ],
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $theirs->id,
                    '@type' => 'MemberAbsence',
                    'id' => $theirs->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $bandMateMembership->id,
                    'display_name' => 'Jo la Basse',
                    'profile_picture_url' => null,
                    'start_date' => '2026-06-20',
                    'end_date' => '2026-06-20',
                    'reason' => null,
                    // Somebody else's absence: readable, not editable.
                    'can_manage' => false,
                    'creation_datetime' => $theirs->creationDatetime->format(\DateTimeInterface::ATOM),
                ],
            ],
            'view' => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_an_admin_may_manage_every_absence(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandMate = UserFactory::new()->create(['username' => 'band_mate', 'email' => 'band_mate@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $bandMateMembership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $bandMate])->create();

        $absence = MemberAbsenceFactory::new([
            'member' => $bandMateMembership,
            'startDate' => new DateTimeImmutable('2026-06-10'),
            'endDate' => new DateTimeImmutable('2026-06-12'),
        ])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/MemberAbsence',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $absence->id,
                    '@type' => 'MemberAbsence',
                    'id' => $absence->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $bandMateMembership->id,
                    'display_name' => $bandMate->username,
                    'profile_picture_url' => null,
                    'start_date' => '2026-06-10',
                    'end_date' => '2026-06-12',
                    'reason' => null,
                    'can_manage' => true,
                    'creation_datetime' => $absence->creationDatetime->format(\DateTimeInterface::ATOM),
                ],
            ],
            'view' => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_the_window_keeps_absences_that_only_touch_its_edge_and_drops_the_rest(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        // Ends on the first day asked for: still overlaps, so it is in.
        $touchingStart = MemberAbsenceFactory::new([
            'member' => $membership,
            'startDate' => new DateTimeImmutable('2026-05-28'),
            'endDate' => new DateTimeImmutable('2026-06-01'),
        ])->create();
        // Starts on the last day asked for: same.
        $touchingEnd = MemberAbsenceFactory::new([
            'member' => $membership,
            'startDate' => new DateTimeImmutable('2026-06-30'),
            'endDate' => new DateTimeImmutable('2026-07-04'),
        ])->create();
        // Entirely before and entirely after: out.
        MemberAbsenceFactory::new([
            'member' => $membership,
            'startDate' => new DateTimeImmutable('2026-05-20'),
            'endDate' => new DateTimeImmutable('2026-05-31'),
        ])->create();
        MemberAbsenceFactory::new([
            'member' => $membership,
            'startDate' => new DateTimeImmutable('2026-07-01'),
            'endDate' => new DateTimeImmutable('2026-07-10'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/MemberAbsence',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $touchingStart->id,
                    '@type' => 'MemberAbsence',
                    'id' => $touchingStart->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $membership->id,
                    'display_name' => $user->username,
                    'profile_picture_url' => null,
                    'start_date' => '2026-05-28',
                    'end_date' => '2026-06-01',
                    'reason' => null,
                    'can_manage' => true,
                    'creation_datetime' => $touchingStart->creationDatetime->format(\DateTimeInterface::ATOM),
                ],
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $touchingEnd->id,
                    '@type' => 'MemberAbsence',
                    'id' => $touchingEnd->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $membership->id,
                    'display_name' => $user->username,
                    'profile_picture_url' => null,
                    'start_date' => '2026-06-30',
                    'end_date' => '2026-07-04',
                    'reason' => null,
                    'can_manage' => true,
                    'creation_datetime' => $touchingEnd->creationDatetime->format(\DateTimeInterface::ATOM),
                ],
            ],
            'view' => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    #[DataProvider('defaultWindows')]
    public function test_the_default_window_runs_from_the_utc_today_to_the_thirtieth_day(string $now, string $firstDay, string $lastDay): void
    {
        self::mockTime($now);
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $membership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $absence = static fn (DateTimeImmutable $start, DateTimeImmutable $end): MemberAbsence => MemberAbsenceFactory::new([
            'member' => $membership,
            'startDate' => $start,
            'endDate' => $end,
        ])->create();

        $first = new DateTimeImmutable($firstDay);
        $last = new DateTimeImmutable($lastDay);
        $absence($first->modify('-10 days'), $first->modify('-1 day'));
        $endingToday = $absence($first->modify('-9 days'), $first);
        $startingOnTheLastDay = $absence($last, $last->modify('+9 days'));
        $absence($last->modify('+1 day'), $last->modify('+10 days'));

        $this->client->loginUser($user);
        $this->client->jsonRequest('GET', '/api/band_spaces/' . $bandSpace->id . '/absences', [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/MemberAbsence',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $endingToday->id,
                    '@type' => 'MemberAbsence',
                    'id' => $endingToday->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $membership->id,
                    'display_name' => $user->username,
                    'profile_picture_url' => null,
                    'start_date' => $first->modify('-9 days')->format('Y-m-d'),
                    'end_date' => $firstDay,
                    'reason' => null,
                    'can_manage' => true,
                    'creation_datetime' => str_replace(' ', 'T', $now) . '+00:00',
                ],
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences/' . $startingOnTheLastDay->id,
                    '@type' => 'MemberAbsence',
                    'id' => $startingOnTheLastDay->id,
                    'band_space_id' => $bandSpace->id,
                    'member_id' => $membership->id,
                    'display_name' => $user->username,
                    'profile_picture_url' => null,
                    'start_date' => $lastDay,
                    'end_date' => $last->modify('+9 days')->format('Y-m-d'),
                    'reason' => null,
                    'can_manage' => true,
                    'creation_datetime' => str_replace(' ', 'T', $now) . '+00:00',
                ],
            ],
        ]);
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function defaultWindows(): iterable
    {
        yield 'just after midnight in Paris, still the day before in UTC' => ['2026-06-14 22:30:00', '2026-06-14', '2026-07-14'];
        yield 'last second of the UTC day' => ['2026-06-14 23:59:59', '2026-06-14', '2026-07-14'];
        yield 'first second of the UTC day' => ['2026-06-15 00:00:00', '2026-06-15', '2026-07-15'];
    }

    public function test_another_band_space_absences_never_leak(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $stranger = UserFactory::new()->create(['username' => 'stranger_user', 'email' => 'stranger@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        $otherBandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $strangerMembership = BandSpaceMembershipFactory::new(['bandSpace' => $otherBandSpace, 'user' => $stranger])->create();

        MemberAbsenceFactory::new([
            'member' => $strangerMembership,
            'startDate' => new DateTimeImmutable('2026-06-10'),
            'endDate' => new DateTimeImmutable('2026-06-12'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/MemberAbsence',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences',
            '@type' => 'Collection',
            'totalItems' => 0,
            'member' => [],
            'view' => [
                '@id' => '/api/band_spaces/' . $bandSpace->id . '/absences?from=2026-06-01&to=2026-06-30',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_an_unparseable_window_bound_names_the_parameter(): void
    {
        // A 422 with a propertyPath rather than the old 400 whose only content was "Date invalide":
        // the parameter is declared with Assert\Date on the operation, so the framework refuses it
        // before the provider is reached and says which one it was.

        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/absences?from=not-a-date',
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Date::INVALID_FORMAT_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'from',
                    'message' => 'Cette valeur n\'est pas une date valide.',
                    'code' => Date::INVALID_FORMAT_ERROR,
                ],
            ],
            'detail' => 'from: Cette valeur n\'est pas une date valide.',
            'type' => '/validation_errors/' . Date::INVALID_FORMAT_ERROR,
            'title' => 'An error occurred',
            'description' => 'from: Cette valeur n\'est pas une date valide.',
        ]);
    }

    public function test_a_non_member_cannot_read_the_absences(): void
    {
        $stranger = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();

        $this->client->loginUser($stranger);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/absences',
            [],
            ['HTTP_ACCEPT' => 'application/ld+json']
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu n\'es pas membre de ce Band Space',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu n\'es pas membre de ce Band Space',
        ]);
    }
}
