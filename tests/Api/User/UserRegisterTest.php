<?php

namespace App\Tests\Api\User;

use App\Entity\BandSpace\BandSpaceInvitation;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\BandSpace\Role;
use App\Repository\User\EmailVerificationCodeRepository;
use App\Repository\UserRepository;
use App\Service\Mail\Brevo\User\EmailVerificationCodeEmail;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceInvitationFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\RemoteTemplateEmail;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserRegisterTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_register(): void
    {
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
        $this->assertFalse($verificationCode->isExpired());
        $this->assertFalse($verificationCode->isUsed());

        // OTP email was sent
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(RemoteTemplateEmail::class, $email);
        $this->assertSame('10', $email->getRemoteTemplate()?->getReference());
        $this->assertEmailAddressContains($email, 'From', 'no-reply@musicall.com');
        $this->assertEmailAddressContains($email, 'To', 'super_email@mail.com');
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
        // The verification code goes out in the stored locale's template.
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(RemoteTemplateEmail::class, $email);
        $this->assertSame('19', $email->getRemoteTemplate()?->getReference());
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

    public function test_register_with_nothing_names_every_missing_field(): void
    {
        $this->client->jsonRequest('POST', '/api/users/register', [], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/0=c1051bb4-d103-4f74-8988-acbcafc7fdc3;1=9ff3fdc4-b214-49db-8718-39c315e33d45;2=c1051bb4-d103-4f74-8988-acbcafc7fdc3;3=c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => "username: Saisis un nom d'utilisateur\nusername: Le nom d'utilisateur doit au moins contenir 3 caractères\nemail: Saisis un email\npassword: Saisis un mot de passe",
            'status' => 422,
            'type' => '/validation_errors/0=c1051bb4-d103-4f74-8988-acbcafc7fdc3;1=9ff3fdc4-b214-49db-8718-39c315e33d45;2=c1051bb4-d103-4f74-8988-acbcafc7fdc3;3=c1051bb4-d103-4f74-8988-acbcafc7fdc3',
            'description' => "username: Saisis un nom d'utilisateur\nusername: Le nom d'utilisateur doit au moins contenir 3 caractères\nemail: Saisis un email\npassword: Saisis un mot de passe",
            'violations' => [
                [
                    'propertyPath' => 'username',
                    'message' => "Saisis un nom d'utilisateur",
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
                [
                    'propertyPath' => 'username',
                    'message' => "Le nom d'utilisateur doit au moins contenir 3 caractères",
                    'code' => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ],
                [
                    'propertyPath' => 'email',
                    'message' => 'Saisis un email',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
                [
                    'propertyPath' => 'password',
                    'message' => 'Saisis un mot de passe',
                    'code' => 'c1051bb4-d103-4f74-8988-acbcafc7fdc3',
                ],
            ],
        ]);
        $this->assertEmailCount(0);
    }

    /** @return iterable<string, array{string}> */
    public static function refusedAddresses(): iterable
    {
        yield 'two dots in a row' => ['jean..dupont@gmail.com'];
        yield 'a dot before the @' => ['jean.dupont.@gmail.com'];
        yield 'a dot first' => ['.jean@gmail.com'];
        yield 'an accent before the @' => ['jérémy@exemple.fr'];
        yield 'an accent in the domain' => ['jean@möller.de'];
    }

    /** An address the mailer cannot send to is refused, and so is an accented one, as before. */
    #[DataProvider('refusedAddresses')]
    public function test_register_refuses_an_address_nothing_can_be_sent_to(string $email): void
    {
        $this->register([], ['email' => $email]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Email::INVALID_FORMAT_ERROR,
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'email: Email invalide',
            'status' => 422,
            'type' => '/validation_errors/' . Email::INVALID_FORMAT_ERROR,
            'description' => 'email: Email invalide',
            'violations' => [
                ['propertyPath' => 'email', 'message' => 'Email invalide', 'code' => Email::INVALID_FORMAT_ERROR],
            ],
        ]);
        $this->assertEmailCount(0);
        $this->assertCount(0, static::getContainer()->get(UserRepository::class)->findAll());
    }

    public function test_register_accepts_an_address_as_long_as_its_column(): void
    {
        $email = str_repeat('a', 60) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 51) . '.com';
        $this->assertSame(180, strlen($email));

        $this->register([], ['email' => $email]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame($email, static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'super_username'])?->email);
    }

    public function test_register_refuses_an_address_longer_than_its_column(): void
    {
        $email = str_repeat('a', 60) . '@' . str_repeat('b', 63) . '.' . str_repeat('c', 52) . '.com';
        $this->assertSame(181, strlen($email));

        $this->register([], ['email' => $email]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Length::TOO_LONG_ERROR,
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'email: L\'email ne peut pas dépasser 180 caractères',
            'status' => 422,
            'type' => '/validation_errors/' . Length::TOO_LONG_ERROR,
            'description' => 'email: L\'email ne peut pas dépasser 180 caractères',
            'violations' => [
                ['propertyPath' => 'email', 'message' => 'L\'email ne peut pas dépasser 180 caractères', 'code' => Length::TOO_LONG_ERROR],
            ],
        ]);
        $this->assertEmailCount(0);
        $this->assertCount(0, static::getContainer()->get(UserRepository::class)->findAll());
    }

    /** @return iterable<string, array{string}> */
    public static function reservedUsernames(): iterable
    {
        yield 'as it is written' => ['MusicAll'];
        yield 'in another case' => ['musicall'];
    }

    #[DataProvider('reservedUsernames')]
    public function test_register_refuses_a_reserved_username(string $username): void
    {
        $this->register([], ['username' => $username]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/music_all_2172c2bd-5a9d-4f22-a559-c124290980a6',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'username: Ce nom d\'utilisateur est réservé',
            'status' => 422,
            'type' => '/validation_errors/music_all_2172c2bd-5a9d-4f22-a559-c124290980a6',
            'description' => 'username: Ce nom d\'utilisateur est réservé',
            'violations' => [
                [
                    'propertyPath' => 'username',
                    'message' => 'Ce nom d\'utilisateur est réservé',
                    'code' => 'music_all_2172c2bd-5a9d-4f22-a559-c124290980a6',
                ],
            ],
        ]);
        $this->assertCount(0, static::getContainer()->get(UserRepository::class)->findAll());
    }

    public function test_register_refuses_a_username_with_a_line_break_at_the_end(): void
    {
        $this->register([], ['username' => "super_username\n"]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Regex::REGEX_FAILED_ERROR,
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'username: Nom d\'utilisateur invalide : seuls les lettres, chiffres, points et underscores sont autorisés.',
            'status' => 422,
            'type' => '/validation_errors/' . Regex::REGEX_FAILED_ERROR,
            'description' => 'username: Nom d\'utilisateur invalide : seuls les lettres, chiffres, points et underscores sont autorisés.',
            'violations' => [
                [
                    'propertyPath' => 'username',
                    'message' => 'Nom d\'utilisateur invalide : seuls les lettres, chiffres, points et underscores sont autorisés.',
                    'code' => Regex::REGEX_FAILED_ERROR,
                ],
            ],
        ]);
        $this->assertCount(0, static::getContainer()->get(UserRepository::class)->findAll());
    }

    public function test_a_code_email_that_fails_to_leave_does_not_fail_the_sign_up(): void
    {
        $failingEmail = $this->createMock(EmailVerificationCodeEmail::class);
        $failingEmail->expects($this->once())->method('send')->willThrowException(new TransportException('The mailer refused the call'));
        self::getContainer()->set(EmailVerificationCodeEmail::class, $failingEmail);

        $this->register([]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame('super_email@mail.com', static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'super_username'])?->email);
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
