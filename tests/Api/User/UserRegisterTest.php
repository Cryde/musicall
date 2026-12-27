<?php

namespace App\Tests\Api\User;

use App\Entity\BandSpace\BandSpaceInvitation;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\BandSpace\Role;
use App\Http\RateLimitedAccess;
use App\Repository\User\EmailVerificationCodeRepository;
use App\Repository\UserRepository;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceInvitationFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\PhpUnit\Attribute\TimeSensitive;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\Policy\FixedWindowLimiter;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserRegisterTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_register(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $userRepository = static::getContainer()->get(UserRepository::class);
        $verificationCodeRepository = static::getContainer()->get(EmailVerificationCodeRepository::class);

        // pre-test: we don't have user in the db
        $this->assertCount(0, $userRepository->findAll());

        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'super_username',
            'password' => 'password',
            'email' => 'super_email@mail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $results = $userRepository->findAll();
        $this->assertCount(1, $results);
        $this->assertSame('super_username', $results[0]->username);
        $this->assertSame('super_email@mail.com', $results[0]->email);
        $this->assertNotSame('password', $results[0]->password); // we assert that we don't record plain text password in db
        $this->assertNull($results[0]->confirmationDatetime); // email not yet confirmed

        // a verification code was created
        $verificationCode = $verificationCodeRepository->findLatestUnusedForUser($results[0]);
        $this->assertNotNull($verificationCode);
        $this->assertSame(0, $verificationCode->attempts);
        $this->assertEquals(new \DateTimeImmutable('2026-06-15 10:15:00'), $verificationCode->expirationDatetime);
        $this->assertFalse($verificationCode->isUsed());

        // OTP email was sent
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertMatchesRegularExpression('/^\d{6} : ton code de confirmation MusicAll 🎵$/', (string) $email->getSubject());
        $this->assertEmailAddressContains($email, 'From', 'no-reply@musicall.com');
        $this->assertEmailAddressContains($email, 'To', 'super_email@mail.com');
    }

    /** What lets confirming the email from this browser log them in (#1616), see EmailConfirmationSignInTest. */
    public function test_a_sign_up_sets_the_email_confirmation_cookie(): void
    {
        self::mockTime('2026-12-26 10:00:00');

        $this->register([]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $cookies = $this->client->getResponse()->headers->getCookies();
        $this->assertSame(
            [[EmailConfirmationCookie::NAME, '2027-01-02 10:00:00', '/', null, true, true, 'strict']],
            array_map(static fn (Cookie $cookie): array => [$cookie->getName(), date('Y-m-d H:i:s', $cookie->getExpiresTime()), $cookie->getPath(), $cookie->getDomain(), $cookie->isSecure(), $cookie->isHttpOnly(), $cookie->getSameSite()], $cookies),
        );
    }

    public function test_register_stores_the_locale_the_request_resolved(): void
    {
        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'super_username',
            'password' => 'password',
            'email' => 'super_email@mail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_ACCEPT_LANGUAGE' => 'en']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'super_username']);
        $this->assertSame(['en', 'en'], [$user?->locale, $user?->registrationLocale]);
        // The verification code goes out in the stored locale.
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertMatchesRegularExpression('/^\d{6}: your MusicAll confirmation code 🎵$/', (string) $email->getSubject());
    }

    /** The site sends the page's language as X-Locale, whatever the browser asks for (#1371). */
    public function test_a_web_sign_up_records_the_language_of_the_page(): void
    {
        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'super_username',
            'password' => 'password',
            'email' => 'super_email@mail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_ACCEPT_LANGUAGE' => 'fr', 'HTTP_X_LOCALE' => 'en']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'super_username']);
        $this->assertSame(['en', 'en'], [$user?->locale, $user?->registrationLocale]);
    }


    public function test_a_web_sign_up_is_recorded_as_web_with_a_password(): void
    {
        $this->register([]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame(['web', 'password', null], $this->registrationOf('super_username'));
    }

    /** @param array<string, string> $headers */
    #[DataProvider('appHeaders')]
    public function test_an_app_sign_up_records_the_app_and_its_version(array $headers, array $expected): void
    {
        $this->register($headers);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame($expected, $this->registrationOf('super_username'));
    }

    public static function appHeaders(): iterable
    {
        yield 'ios' => [['HTTP_X_CLIENT_PLATFORM' => 'ios', 'HTTP_X_CLIENT_VERSION' => '1.13.0'], ['ios', 'password', '1.13.0']];
        yield 'android with a build number' => [['HTTP_X_CLIENT_PLATFORM' => 'android', 'HTTP_X_CLIENT_VERSION' => '1.13.0+42'], ['android', 'password', '1.13.0+42']];
        yield 'android without a version' => [['HTTP_X_CLIENT_PLATFORM' => 'android'], ['android', 'password', null]];
    }

    /** The headers are client supplied and only feed statistics: anything unexpected is dropped, never refused. */
    #[DataProvider('invalidAppHeaders')]
    public function test_an_invalid_client_header_is_ignored(array $headers, array $expected): void
    {
        $this->register($headers);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame($expected, $this->registrationOf('super_username'));
    }

    public static function invalidAppHeaders(): iterable
    {
        yield 'unknown platform' => [['HTTP_X_CLIENT_PLATFORM' => 'windows', 'HTTP_X_CLIENT_VERSION' => '1.13.0'], ['web', 'password', null]];
        yield 'platform in another case' => [['HTTP_X_CLIENT_PLATFORM' => 'IOS', 'HTTP_X_CLIENT_VERSION' => '1.13.0'], ['web', 'password', null]];
        yield 'platform a server value' => [['HTTP_X_CLIENT_PLATFORM' => 'unknown_app'], ['web', 'password', null]];
        yield 'version without a platform' => [['HTTP_X_CLIENT_VERSION' => '1.13.0'], ['web', 'password', null]];
        yield 'version not a version' => [['HTTP_X_CLIENT_PLATFORM' => 'ios', 'HTTP_X_CLIENT_VERSION' => "1.13.0'; DROP TABLE fos_user"], ['ios', 'password', null]];
        yield 'version too long' => [['HTTP_X_CLIENT_PLATFORM' => 'ios', 'HTTP_X_CLIENT_VERSION' => '1.13.0+' . str_repeat('9', 40)], ['ios', 'password', null]];
        yield 'version with a trailing newline' => [['HTTP_X_CLIENT_PLATFORM' => 'android', 'HTTP_X_CLIENT_VERSION' => "1.13.0\n"], ['android', 'password', null]];
    }

    public function test_a_web_sign_up_records_the_campaign_of_its_visit(): void
    {
        $this->register([], [
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'pmax-musiciens',
            'referrer_host' => 'www.google.com',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame(['google', 'cpc', 'pmax-musiciens', 'www.google.com'], $this->campaignOf('super_username'));
    }

    public function test_a_sign_up_without_a_campaign_records_none(): void
    {
        $this->register([]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame([null, null, null, null], $this->campaignOf('super_username'));
    }

    /**
     * Client supplied and only feeding statistics (#1369): a value that is not what a browser sends is dropped,
     * and the sign-up goes through all the same.
     *
     * @param array<string, mixed> $campaign
     * @param array{?string, ?string, ?string, ?string} $expected
     */
    #[DataProvider('campaignsToClean')]
    public function test_a_campaign_value_is_cleaned_or_dropped_without_failing_the_sign_up(array $campaign, array $expected): void
    {
        $this->register([], $campaign);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame($expected, $this->campaignOf('super_username'));
    }

    /** @return iterable<string, array{array<string, mixed>, array{?string, ?string, ?string, ?string}}> */
    public static function campaignsToClean(): iterable
    {
        yield 'too long' => [
            ['utm_source' => str_repeat('a', 101), 'utm_medium' => 'cpc', 'utm_campaign' => 'pmax', 'referrer_host' => str_repeat('a', 254)],
            [null, 'cpc', 'pmax', null],
        ];
        yield 'control characters' => [
            ['utm_source' => "goo\u{0007}gle", 'utm_medium' => "c\0pc", 'utm_campaign' => "pmax\nmusiciens", 'referrer_host' => "www.google\u{0007}.com"],
            [null, null, null, null],
        ];
        yield 'not strings' => [
            ['utm_source' => ['google'], 'utm_medium' => 42, 'utm_campaign' => true, 'referrer_host' => ['host' => 'www.google.com']],
            [null, null, null, null],
        ];
        yield 'a URL as the referrer, markup as a campaign' => [
            ['utm_source' => 'google', 'utm_campaign' => '<b>pmax</b>', 'referrer_host' => 'https://www.google.com/search?q=musicall'],
            ['google', null, null, null],
        ];
        yield 'trimmed and lowercased' => [
            ['utm_source' => '  Google ', 'utm_medium' => 'CPC', 'utm_campaign' => 'PMax-Musiciens', 'referrer_host' => ' WWW.Google.COM '],
            ['google', 'cpc', 'pmax-musiciens', 'www.google.com'],
        ];
        // Back on the site from a failed Google or Apple sign-in: they did not bring the visitor.
        yield 'a sign-in provider as the referrer' => [
            ['utm_source' => 'newsletter', 'referrer_host' => 'accounts.google.com'],
            ['newsletter', null, null, null],
        ];
        yield 'Apple sign-in as the referrer' => [
            ['referrer_host' => 'appleid.apple.com'],
            [null, null, null, null],
        ];
    }

    /** The apps measure no campaign: what an app would send is ignored. */
    public function test_an_app_sign_up_records_no_campaign(): void
    {
        $this->register(['HTTP_X_CLIENT_PLATFORM' => 'android', 'HTTP_X_CLIENT_VERSION' => '1.13.0'], ['utm_source' => 'google', 'referrer_host' => 'www.google.com']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame([null, null, null, null], $this->campaignOf('super_username'));
    }

    /**
     * Anyone can register with an address they do not own (#1353): the invitation waits for the email to
     * be confirmed, so the band gets no unconfirmed member and the real owner still finds it pending.
     */
    public function test_registering_an_invited_email_does_not_join_the_band_before_it_is_confirmed(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create(['username' => 'band_admin', 'email' => 'admin@example.com']);
        $bandSpace = BandSpaceFactory::new()->create(['name' => 'The Rockers']);
        BandSpaceMembershipFactory::new()->create(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin]);
        $invitation = BandSpaceInvitationFactory::new()->create(['bandSpace' => $bandSpace, 'invitedBy' => $admin, 'email' => 'super_email@mail.com']);

        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'super_username',
            'password' => 'password',
            'email' => 'super_email@mail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());

        $this->assertSame([
            'members' => [['band_admin', 'admin', 'active']],
            'invitation' => ['pending', null],
        ], $this->bandOf((string) $invitation->id));
        $this->assertSame([], self::getContainer()->get(RecordingHub::class)->updates);
    }

    public function test_register_with_bad_input_1(): void
    {
        // here we check common error in all 3 inputs
        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'a',
            'password' => 'pass',
            'email' => 'email',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/0=9ff3fdc4-b214-49db-8718-39c315e33d45;1=bd79c0ab-ddba-46cc-a703-a7a4b08de310;2=9ff3fdc4-b214-49db-8718-39c315e33d45',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'username: Le nom d\'utilisateur doit au moins contenir 3 caractères
email: Email invalide
password: Le mot de passe doit au moins contenir 8 caractères',
            'status' => 422,
            'type' => '/validation_errors/0=9ff3fdc4-b214-49db-8718-39c315e33d45;1=bd79c0ab-ddba-46cc-a703-a7a4b08de310;2=9ff3fdc4-b214-49db-8718-39c315e33d45',
            'description' => 'username: Le nom d\'utilisateur doit au moins contenir 3 caractères
email: Email invalide
password: Le mot de passe doit au moins contenir 8 caractères',
            'violations' => [
                [
                              'propertyPath' => 'username',
            'message' => 'Le nom d\'utilisateur doit au moins contenir 3 caractères',
            'code' => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ],
                [
                         'propertyPath' => 'email',
            'message' => 'Email invalide',
            'code' => 'bd79c0ab-ddba-46cc-a703-a7a4b08de310',
                ],
                [
                               'propertyPath' => 'password',
            'message' => 'Le mot de passe doit au moins contenir 8 caractères',
            'code' => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ],
            ]
        ]);
        $this->assertEmailCount(0);
    }

    public function test_register_with_bad_input_2(): void
    {
        // here we check bad username format
        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'Lors Username',
            'password' => 'password',
            'email' => 'email@gmail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/de1e3db3-5ed4-4941-aae4-59f3667cc3a3',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'username: Nom d\'utilisateur invalide : seuls les lettres, chiffres, points et underscores sont autorisés.',
            'status' => 422,
            'type' => '/validation_errors/de1e3db3-5ed4-4941-aae4-59f3667cc3a3',
            'description' => 'username: Nom d\'utilisateur invalide : seuls les lettres, chiffres, points et underscores sont autorisés.',
            'violations' => [
                [
                    'propertyPath' => 'username',
                    'message' => 'Nom d\'utilisateur invalide : seuls les lettres, chiffres, points et underscores sont autorisés.',
                    'code' => 'de1e3db3-5ed4-4941-aae4-59f3667cc3a3',
                ],
            ]
        ]);
        $this->assertEmailCount(0);
    }

    public function test_register_with_bad_input_3(): void
    {
        // here we test a username already taken !
        /** @var User $user */
        UserFactory::new()->asBaseUser()->create(['username' => 'username_taken', 'email' => 'base_user1@email.com']);

        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'username_taken',
            'password' => 'password',
            'email' => 'email@gmail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/23bd9dbf-6b9b-41cd-a99e-4844bcf3077f',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'username: Ce nom d\'utilisateur est déjà pris',
            'status' => 422,
            'type' => '/validation_errors/23bd9dbf-6b9b-41cd-a99e-4844bcf3077f',
            'description' => 'username: Ce nom d\'utilisateur est déjà pris',
            'violations' => [
                [
                    'propertyPath' => 'username',
                    'message' => 'Ce nom d\'utilisateur est déjà pris',
                    'code' => '23bd9dbf-6b9b-41cd-a99e-4844bcf3077f',
                ],
            ]
        ]);
        $this->assertEmailCount(0);
    }

    public function test_register_with_bad_input_4(): void
    {
        // here we test a email already taken !
        /** @var User $user */
        UserFactory::new()->asBaseUser()->create(['username' => 'username', 'email' => 'email_taken@email.com']);

        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'username_2',
            'password' => 'password',
            'email' => 'email_taken@email.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/23bd9dbf-6b9b-41cd-a99e-4844bcf3077f',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'email: Cet email est déjà utilisé',
            'status' => 422,
            'type' => '/validation_errors/23bd9dbf-6b9b-41cd-a99e-4844bcf3077f',
            'description' => 'email: Cet email est déjà utilisé',
            'violations' => [
                [
                    'propertyPath' => 'email',
                    'message' => 'Cet email est déjà utilisé',
                    'code' => '23bd9dbf-6b9b-41cd-a99e-4844bcf3077f',
                ],
            ]
        ]);
        $this->assertEmailCount(0);
    }

    /**
     * « Cet email est déjà utilisé » tells whether an address has an account, so once the attempts
     * are spent the answer is a 429 and never that verdict (#1119).
     */
    public function test_an_exhausted_attempt_budget_answers_before_saying_an_email_is_taken(): void
    {
        UserFactory::new()->create(['username' => 'existing', 'email' => 'taken@mail.com']);
        /** @var RateLimiterFactoryInterface $limiter */
        $limiter = self::getContainer()->get('limiter.registration_attempt');
        $limiter->create('127.0.0.1')->consume(20);

        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'curious_user',
            'password' => 'password',
            'email' => 'taken@mail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/429',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Rate Limit Exceeded',
            'status' => 429,
            'type' => '/errors/429',
            'description' => 'Rate Limit Exceeded',
        ]);
    }

    /** The page says in how many minutes to try again (#1622). Installed apps read this body, so only the header is new. */
    #[TimeSensitive(FixedWindowLimiter::class)]
    #[TimeSensitive(RateLimitedAccess::class)]
    public function test_the_fourth_sign_up_of_the_hour_says_when_to_try_again(): void
    {
        ClockMock::withClockMock(strtotime('2026-12-27 10:00:00'));
        /** @var RateLimiterFactoryInterface $limiter */
        $limiter = self::getContainer()->get('limiter.registration');
        $limiter->create('127.0.0.1')->consume(3);
        ClockMock::sleep(600);

        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'fourth_member',
            'password' => 'password',
            'email' => 'fourth@mail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertResponseHeaderSame('Retry-After', '3000');
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/429',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Rate Limit Exceeded',
            'status' => 429,
            'type' => '/errors/429',
            'description' => 'Rate Limit Exceeded',
        ]);
        $this->assertEmailCount(0);
    }

    public function test_register_with_logged_user(): void
    {
        /** @var User $user */
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com']);

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'abc',
            'password' => 'password',
            'email' => 'email@gmail.com',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/400',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu es déjà connecté',
            'status' => 400,
            'type' => '/errors/400',
            'description' => 'Tu es déjà connecté',
        ]);

        $this->assertEmailCount(0);
    }

    /** The web sends every email switch of its sign-up box (#1445). */
    public function test_the_emails_chosen_at_sign_up_are_stored(): void
    {
        $this->register([], [
            'marketing' => true,
            'site_news' => false,
            'activity_reminder' => false,
            'weekly_recap' => true,
            'message_received' => false,
            'publication_comment' => true,
            'forum_reply' => false,
            'band_agenda_reminder' => false,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame([
            'marketing' => true,
            'siteNews' => false,
            'activityReminder' => false,
            'weeklyRecap' => true,
            'messageReceived' => false,
            'publicationComment' => true,
            'forumReply' => false,
            'bandAgendaReminder' => false,
            'pushMessageReceived' => true,
        ], $this->emailPreferencesOf('super_username'));
    }

    public function test_an_email_left_out_at_sign_up_keeps_its_default(): void
    {
        $this->register([], ['marketing' => true, 'message_received' => null]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame([
            'marketing' => true,
            'siteNews' => true,
            'activityReminder' => true,
            'weeklyRecap' => true,
            'messageReceived' => true,
            'publicationComment' => true,
            'forumReply' => true,
            'bandAgendaReminder' => true,
            'pushMessageReceived' => true,
        ], $this->emailPreferencesOf('super_username'));
    }

    /** The app sends no choice: no row, so the defaults apply as before. */
    public function test_a_sign_up_without_email_choices_stores_no_preference(): void
    {
        $this->register([]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertNull($this->emailPreferencesOf('super_username'));
    }

    public function test_email_choices_sent_as_null_store_no_preference(): void
    {
        $this->register([], ['marketing' => null, 'site_news' => null, 'message_received' => null]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertNull($this->emailPreferencesOf('super_username'));
    }

    public function test_an_email_choice_that_is_not_a_boolean_is_refused(): void
    {
        $this->register([], ['site_news' => 'yes']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/ba785a8c-82cb-4283-967c-3cf342181b40',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'site_news',
                    'message' => 'Cette valeur doit être de type bool|null.',
                    'code' => 'ba785a8c-82cb-4283-967c-3cf342181b40',
                ],
            ],
            'detail' => 'site_news: Cette valeur doit être de type bool|null.',
            'description' => 'site_news: Cette valeur doit être de type bool|null.',
            'type' => '/validation_errors/ba785a8c-82cb-4283-967c-3cf342181b40',
            'title' => 'An error occurred',
        ]);
        $this->assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'super_username']));
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $fields added to the body
     */
    private function register(array $headers, array $fields = []): void
    {
        $this->client->jsonRequest('POST', '/api/users/register', [
            'username' => 'super_username',
            'password' => 'password',
            'email' => 'super_email@mail.com',
            ...$fields,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', ...$headers]);
    }

    /** @return array<string, bool>|null the email switches stored for the account, and one push switch left alone; null without a row */
    private function emailPreferencesOf(string $username): ?array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => $username]);
        $this->assertInstanceOf(User::class, $user);
        $preference = $user->notificationPreference;
        if ($preference === null) {
            return null;
        }

        return [
            'marketing' => $preference->marketing,
            'siteNews' => $preference->siteNews,
            'activityReminder' => $preference->activityReminder,
            'weeklyRecap' => $preference->weeklyRecap,
            'messageReceived' => $preference->messageReceived,
            'publicationComment' => $preference->publicationComment,
            'forumReply' => $preference->forumReply,
            'bandAgendaReminder' => $preference->bandAgendaReminder,
            'pushMessageReceived' => $preference->pushMessageReceived,
        ];
    }

    /** @return array{?string, ?string, ?string, ?string} the utm_source, utm_medium, utm_campaign and referrer host stored for the account */
    private function campaignOf(string $username): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => $username]);
        $this->assertInstanceOf(User::class, $user);

        return [$user->registrationUtmSource, $user->registrationUtmMedium, $user->registrationUtmCampaign, $user->registrationReferrerHost];
    }

    /** @return array{string, string, ?string} the platform, method and app version stored for the account */
    private function registrationOf(string $username): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => $username]);
        $this->assertInstanceOf(User::class, $user);

        return [$user->registrationPlatform->value, $user->registrationMethod->value, $user->registrationAppVersion];
    }

    /**
     * The invitation's band read back from the database: its members, and what became of the invitation.
     *
     * @return array{members: list<array{string, string, string}>, invitation: array{string, ?string}}
     */
    private function bandOf(string $invitationId): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $invitation = $entityManager->find(BandSpaceInvitation::class, $invitationId);
        $this->assertInstanceOf(BandSpaceInvitation::class, $invitation);
        $members = array_map(
            static fn (BandSpaceMembership $membership): array => [$membership->user->username, $membership->role->value, $membership->status->value],
            $entityManager->getRepository(BandSpaceMembership::class)->findBy(['bandSpace' => $invitation->bandSpace]),
        );
        sort($members);

        return ['members' => $members, 'invitation' => [$invitation->status->value, $invitation->existingUser?->username]];
    }
}
