<?php

declare(strict_types=1);

namespace App\Tests\Api\Admin\Dashboard;

use App\Entity\Musician\MusicianAnnounce;
use App\Entity\Search\MusicianSearchLog;
use App\Enum\Search\MusicianSearchKind;
use App\Enum\User\ClientPlatform;
use App\Enum\User\RegistrationMethod;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Attribute\InstrumentFactory;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\Comment\CommentFactory;
use App\Tests\Factory\Forum\ForumPostFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\MusicianAnnounceFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class TimeSeriesMetricsTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_time_series_registrations(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');

        // Create a user registered today
        UserFactory::new()->with([
            'creationDatetime' => new \DateTimeImmutable(),
            'email' => 'today@test.com',
            'username' => 'today_user',
            'password' => UserFactory::DEFAULT_PASSWORD,
            'confirmationDatetime' => new \DateTimeImmutable(),
        ])->create();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations&from=' . $todayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'registrations',
            'from' => $todayStr,
            'to' => $todayStr,
            'data_points' => [
                [
                    'date_label' => $todayStr,
                    'count' => 1,
                ],
            ],
            'total' => 1,
        ]);
    }

    public function test_get_time_series_registrations_by_platform(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationPlatform' => ClientPlatform::Android]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationPlatform' => ClientPlatform::Android]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationPlatform' => ClientPlatform::Web]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-1 day'), 'registrationPlatform' => ClientPlatform::Ios]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-1 day'), 'registrationPlatform' => ClientPlatform::UnknownApp]);
        // Outside the range
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-10 days'), 'registrationPlatform' => ClientPlatform::Ios]);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations_by_platform&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'registrations_by_platform',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $yesterdayStr, 'segment' => 'ios', 'count' => 1],
                ['date_label' => $yesterdayStr, 'segment' => 'unknown_app', 'count' => 1],
                ['date_label' => $todayStr, 'segment' => 'android', 'count' => 2],
                ['date_label' => $todayStr, 'segment' => 'web', 'count' => 1],
            ],
            'total' => 5,
        ]);
    }

    public function test_get_time_series_registrations_by_method(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $todayStr = (new \DateTimeImmutable())->format('Y-m-d');

        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationMethod' => RegistrationMethod::Password]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationMethod' => RegistrationMethod::Google]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationMethod' => RegistrationMethod::Google]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationMethod' => RegistrationMethod::Apple]);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations_by_method&from=' . $todayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'registrations_by_method',
            'from' => $todayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $todayStr, 'segment' => 'apple', 'count' => 1],
                ['date_label' => $todayStr, 'segment' => 'google', 'count' => 2],
                ['date_label' => $todayStr, 'segment' => 'password', 'count' => 1],
            ],
            'total' => 4,
        ]);
    }

    /** By the language the account was created in, not the one it has switched to since (#1371). */
    public function test_get_time_series_registrations_by_locale(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $todayStr = (new \DateTimeImmutable())->format('Y-m-d');

        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationLocale' => 'fr', 'locale' => 'fr']);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationLocale' => 'en', 'locale' => 'en']);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationLocale' => 'en', 'locale' => 'fr']);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations_by_locale&from=' . $todayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'registrations_by_locale',
            'from' => $todayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $todayStr, 'segment' => 'en', 'count' => 2],
                ['date_label' => $todayStr, 'segment' => 'fr', 'count' => 1],
            ],
            'total' => 3,
        ]);
    }

    /** Web sign-ups by the campaign's utm_source, else the referring site, else « (direct) » (#1369). */
    public function test_get_time_series_registrations_by_source(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationUtmSource' => 'google', 'registrationReferrerHost' => 'www.google.com']);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationUtmSource' => 'google']);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationReferrerHost' => 'www.facebook.com']);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationUtmMedium' => 'email', 'registrationUtmCampaign' => 'relance']);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-1 day')]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-1 day'), 'registrationReferrerHost' => 'www.facebook.com']);
        // The apps record no campaign: they would only swell « (direct) »
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationPlatform' => ClientPlatform::Android]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-1 day'), 'registrationPlatform' => ClientPlatform::Ios]);
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable(), 'registrationPlatform' => ClientPlatform::UnknownApp]);
        // Outside the range
        UserFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-10 days'), 'registrationUtmSource' => 'google']);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations_by_source&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'registrations_by_source',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $yesterdayStr, 'segment' => '(direct)', 'count' => 1],
                ['date_label' => $yesterdayStr, 'segment' => 'www.facebook.com', 'count' => 1],
                ['date_label' => $todayStr, 'segment' => '(direct)', 'count' => 1],
                ['date_label' => $todayStr, 'segment' => 'google', 'count' => 2],
                ['date_label' => $todayStr, 'segment' => 'www.facebook.com', 'count' => 1],
            ],
            'total' => 6,
        ]);
    }

    /** Each member counts once, on the day they were last seen: their activity, or their last login when none was recorded (#1024). */
    public function test_get_time_series_logins_counts_members_on_the_day_they_were_last_seen(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        UserFactory::new()->create([
            'lastLoginDatetime' => new \DateTimeImmutable('2026-05-01 09:00:00'),
            'lastActivityDatetime' => new \DateTimeImmutable('2026-08-02 10:00:00'),
        ]);
        UserFactory::new()->create([
            'lastLoginDatetime' => new \DateTimeImmutable('2026-08-01 09:00:00'),
            'lastActivityDatetime' => null,
        ]);
        // Signed in within the range, last seen after it
        UserFactory::new()->create([
            'lastLoginDatetime' => new \DateTimeImmutable('2026-08-03 09:00:00'),
            'lastActivityDatetime' => new \DateTimeImmutable('2026-11-01 09:00:00'),
        ]);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=logins&from=2026-08-01&to=2026-08-03');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'logins',
            'from' => '2026-08-01',
            'to' => '2026-08-03',
            'data_points' => [
                [
                    'date_label' => '2026-08-01',
                    'count' => 1,
                ],
                [
                    'date_label' => '2026-08-02',
                    'count' => 1,
                ],
            ],
            'total' => 2,
        ]);
    }

    public function test_get_time_series_comments(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        // 2 comments today
        CommentFactory::new(['creationDatetime' => new \DateTimeImmutable()])->create();
        CommentFactory::new(['creationDatetime' => new \DateTimeImmutable()])->create();
        // 1 comment yesterday (in range)
        CommentFactory::new(['creationDatetime' => new \DateTimeImmutable('-1 day')])->create();
        // 1 comment outside range (should be excluded)
        CommentFactory::new(['creationDatetime' => new \DateTimeImmutable('-10 days')])->create();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=comments&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'comments',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $yesterdayStr, 'count' => 1],
                ['date_label' => $todayStr, 'count' => 2],
            ],
            'total' => 3,
        ]);
    }

    public function test_get_time_series_forum_posts(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        // 3 posts today
        ForumPostFactory::new(['creationDatetime' => new \DateTimeImmutable()])->create();
        ForumPostFactory::new(['creationDatetime' => new \DateTimeImmutable()])->create();
        ForumPostFactory::new(['creationDatetime' => new \DateTimeImmutable()])->create();
        // 1 post outside range (should be excluded)
        ForumPostFactory::new(['creationDatetime' => new \DateTimeImmutable('-5 days')])->create();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=forum_posts&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'forum_posts',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $todayStr, 'count' => 3],
            ],
            'total' => 3,
        ]);
    }

    public function test_get_time_series_musician_announces(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        // 1 musician announce today + 1 band announce today (both count)
        MusicianAnnounceFactory::new([
            'creationDatetime' => new \DateTimeImmutable(),
            'type' => MusicianAnnounce::TYPE_MUSICIAN,
        ])->create();
        MusicianAnnounceFactory::new([
            'creationDatetime' => new \DateTimeImmutable(),
            'type' => MusicianAnnounce::TYPE_BAND,
        ])->create();
        // 1 outside range (should be excluded)
        MusicianAnnounceFactory::new([
            'creationDatetime' => new \DateTimeImmutable('-7 days'),
            'type' => MusicianAnnounce::TYPE_MUSICIAN,
        ])->create();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=musician_announces&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'musician_announces',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $todayStr, 'count' => 2],
            ],
            'total' => 2,
        ]);
    }

    public function test_get_time_series_musician_searches_and_ai_searches_apart(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        foreach ([MusicianSearchKind::Filters, MusicianSearchKind::Filters, MusicianSearchKind::Ai] as $kind) {
            $entityManager->persist(new MusicianSearchLog($kind, hash('sha256', 'visitor'), new \DateTimeImmutable()));
        }
        // Outside the range.
        $entityManager->persist(new MusicianSearchLog(MusicianSearchKind::Filters, hash('sha256', 'visitor'), new \DateTimeImmutable('-7 days')));
        $entityManager->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=musician_searches&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'musician_searches',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $todayStr, 'count' => 2],
            ],
            'total' => 2,
        ]);
    }

    public function test_get_time_series_not_logged(): void
    {
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations&from=' . $today . '&to=' . $today);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_get_time_series_band_spaces(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        BandSpaceFactory::new()->many(2)->create(['creationDatetime' => new \DateTimeImmutable()]);
        BandSpaceFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-1 day')]);
        // Outside the range.
        BandSpaceFactory::new()->create(['creationDatetime' => new \DateTimeImmutable('-5 days')]);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=band_spaces&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'band_spaces',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $yesterdayStr, 'count' => 1],
                ['date_label' => $todayStr, 'count' => 2],
            ],
            'total' => 3,
        ]);
    }

    public function test_get_time_series_band_chat_messages_leaves_direct_messages_and_leaving_spaces_out(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $today = new \DateTimeImmutable();
        $todayStr = $today->format('Y-m-d');
        $yesterdayStr = $today->modify('-1 day')->format('Y-m-d');

        $channel = MessageThreadFactory::new()->create(['bandSpace' => BandSpaceFactory::new()->create(), 'name' => 'general']);
        MessageFactory::new()->many(2)->create(['thread' => $channel, 'creationDatetime' => new \DateTimeImmutable()]);
        // A direct message, and a space pending deletion.
        MessageFactory::new()->create(['creationDatetime' => new \DateTimeImmutable()]);
        $leaving = BandSpaceFactory::new()->create(['deletionScheduledDatetime' => new \DateTimeImmutable('+20 days')]);
        MessageFactory::new()->create([
            'thread' => MessageThreadFactory::new()->create(['bandSpace' => $leaving, 'name' => 'general']),
            'creationDatetime' => new \DateTimeImmutable(),
        ]);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=band_chat_messages&from=' . $yesterdayStr . '&to=' . $todayStr);
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/TimeSeriesMetrics',
            '@id' => '/api/admin/dashboard/time-series',
            '@type' => 'TimeSeriesMetrics',
            'metric' => 'band_chat_messages',
            'from' => $yesterdayStr,
            'to' => $todayStr,
            'data_points' => [
                ['date_label' => $todayStr, 'count' => 2],
            ],
            'total' => 2,
        ]);
    }

    public function test_get_time_series_as_normal_user(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=registrations&from=' . $today . '&to=' . $today);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_get_time_series_missing_metric(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?from=' . $today . '&to=' . $today);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_get_time_series_invalid_metric(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $today = (new \DateTimeImmutable())->format('Y-m-d');

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/admin/dashboard/time-series?metric=invalid&from=' . $today . '&to=' . $today);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
