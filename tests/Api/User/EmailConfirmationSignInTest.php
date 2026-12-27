<?php

declare(strict_types=1);

namespace App\Tests\Api\User;

use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\BandSpace\Role;
use App\Repository\UserRepository;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\RecordingHub;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceInvitationFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\User\EmailVerificationCodeFactory;
use App\Tests\Factory\User\UserFactory;
use App\Tests\JwtPayload;
use App\Tests\SessionCookies;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Confirming an email logs the person in, only from the browser they signed up or typed their password in (#1616). */
#[ResetDatabase]
class EmailConfirmationSignInTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    // Over https, or the client's cookie jar would hold the Secure cookies back.
    private const string BASE_URL = 'https://musicall.test';
    private const string CODE = '123456';
    private const string EMAIL = 'nouveau@example.com';
    private const array LD_JSON = ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'];

    public function test_signing_up_then_confirming_in_the_same_browser_opens_a_session(): void
    {
        $this->client->jsonRequest('POST', self::BASE_URL . '/api/users/register', [
            'username' => 'nouveau',
            'password' => 'password',
            'email' => self::EMAIL,
        ], self::LD_JSON);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $code = substr((string) $email->getSubject(), 0, 6);

        $this->confirm($code);

        $this->assertConfirmedAndLoggedIn();

        // The cookies alone are a working session.
        $this->client->request('GET', self::BASE_URL . '/api/users/self');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserSelf',
            '@id' => '/api/users/self',
            '@type' => 'UserSelf',
            'id' => self::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'nouveau'])?->id,
            'username' => 'nouveau',
            'email' => self::EMAIL,
            'roles' => ['ROLE_USER'],
            'profile_picture' => null,
            'username_changed_datetime' => null,
            'has_password' => true,
            'locale' => 'fr',
            'has_mobile_app' => false,
        ]);
    }

    public function test_a_login_refused_before_the_confirmation_then_confirming_opens_a_session(): void
    {
        $this->unconfirmedUserWithCode();
        $this->client->jsonRequest('POST', self::BASE_URL . '/api/login_check', ['username' => 'nouveau', 'password' => 'password']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->confirm(self::CODE);

        $this->assertConfirmedAndLoggedIn();
    }

    public function test_the_session_is_the_one_a_password_login_opens(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = $this->unconfirmedUserWithCode();
        $this->holdCookie($this->cookieFor($user));

        $this->confirm(self::CODE);

        $this->assertConfirmedAndLoggedIn();
        // The reference set of UserLoginTest.
        $this->assertSame([
            'jwt_hp' => ['expires' => 'now + token_ttl', 'path' => '/', 'domain' => null, 'secure' => true, 'httpOnly' => false, 'sameSite' => 'strict', 'partitioned' => false],
            'jwt_s' => ['expires' => 'session', 'path' => '/', 'domain' => null, 'secure' => true, 'httpOnly' => true, 'sameSite' => 'strict', 'partitioned' => false],
            'refresh_token' => ['expires' => 'now + refresh_ttl', 'path' => '/', 'domain' => null, 'secure' => true, 'httpOnly' => true, 'sameSite' => 'lax', 'partitioned' => false],
        ], SessionCookies::describe($this->client->getResponse()->headers->getCookies(), self::getContainer()));
        $this->assertEquals(new \DateTimeImmutable('2026-06-15 10:00:00'), $this->reload($user)->lastLoginDatetime, 'It counts as a login');
    }

    public function test_without_the_cookie_the_email_is_confirmed_and_no_session_opens(): void
    {
        $user = $this->unconfirmedUserWithCode();

        $this->confirm(self::CODE);

        $this->assertConfirmedWithoutSession($user);
    }

    /** @return iterable<string, array{\Closure(self, User): string}> */
    public static function cookiesThatProveNothing(): iterable
    {
        yield 'expired' => [static function (self $test, User $user): string {
            self::mockTime('-7 days -1 minute');
            $value = $test->cookieFor($user);
            self::mockTime(false);

            return $value;
        }];
        yield 'signature altered' => [static function (self $test, User $user): string {
            $value = $test->cookieFor($user);

            return substr($value, 0, -10) . strrev(substr($value, -10));
        }];
        yield 'expiry pushed back' => [static function (self $test, User $user): string {
            [$expires, $hash] = explode('.', $test->cookieFor($user), 2);

            return ((int) $expires + 3600) . '.' . $hash;
        }];
        yield 'another account' => [static fn (self $test, User $user): string => $test->cookieFor(UserFactory::new()->asBaseUser()->create([
            'username' => 'someone_else',
            'email' => 'someone@example.com',
            'confirmationDatetime' => null,
        ]))];
        yield 'signed before the password was reset' => [static function (self $test, User $user): string {
            $value = $test->cookieFor($user);
            $user->password = 'the hash of a new password';
            self::getContainer()->get(EntityManagerInterface::class)->flush();

            return $value;
        }];
        yield 'not a signed value' => [static fn (): string => 'nonsense'];
        yield 'empty' => [static fn (): string => ''];
    }

    /** @param \Closure(self, User): string $cookieValue */
    #[DataProvider('cookiesThatProveNothing')]
    public function test_a_cookie_that_proves_nothing_confirms_the_email_and_opens_no_session(\Closure $cookieValue): void
    {
        $user = $this->unconfirmedUserWithCode();
        $this->holdCookie($cookieValue($this, $user));

        $this->confirm(self::CODE);

        $this->assertConfirmedWithoutSession($user);
    }

    /** No firewall runs its user checker here, so nothing else would refuse them. */
    public function test_a_suspended_account_gets_no_session(): void
    {
        $user = $this->unconfirmedUserWithCode(['suspensionDatetime' => new \DateTimeImmutable('2026-10-01')]);
        $this->holdCookie($this->cookieFor($user));

        $this->confirm(self::CODE);

        $this->assertConfirmedWithoutSession($user);
    }

    public function test_a_wrong_code_opens_nothing_even_with_the_cookie(): void
    {
        $user = $this->unconfirmedUserWithCode();
        $this->holdCookie($this->cookieFor($user));

        $this->confirm('999999');

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/400',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'invalid_code',
            'status' => 400,
            'type' => '/errors/400',
            'description' => 'invalid_code',
        ]);
        $this->assertSame([], $this->client->getResponse()->headers->getCookies());
        $this->assertNull($this->reload($user)->confirmationDatetime);
    }

    /** RegisterConfirmCodeTest covers the same without a session. */
    public function test_an_invited_email_still_joins_its_band_and_the_band_hears_about_it(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create(['username' => 'band_admin', 'email' => 'admin@example.com']);
        $bandSpace = BandSpaceFactory::new()->create(['name' => 'The Rockers']);
        BandSpaceMembershipFactory::new()->create(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin]);
        BandSpaceInvitationFactory::new()->create(['bandSpace' => $bandSpace, 'invitedBy' => $admin, 'email' => self::EMAIL]);
        $user = $this->unconfirmedUserWithCode();
        $this->holdCookie($this->cookieFor($user));

        $this->confirm(self::CODE);

        $this->assertConfirmedAndLoggedIn();
        $memberships = self::getContainer()->get(EntityManagerInterface::class)->getRepository(BandSpaceMembership::class)->findBy(['bandSpace' => $bandSpace->id]);
        $this->assertEqualsCanonicalizing(['band_admin', 'nouveau'], array_map(static fn (BandSpaceMembership $membership): string => $membership->user->username, $memberships));
        $signals = array_filter(
            self::getContainer()->get(RecordingHub::class)->updates,
            static fn (Update $update): bool => str_contains($update->getData(), '"band_space_changed"'),
        );
        $this->assertEqualsCanonicalizing([
            '/users/' . $admin->id . '/notifications',
            '/users/' . $user->id . '/notifications',
        ], array_merge(...array_map(static fn (Update $update): array => $update->getTopics(), array_values($signals))));
    }

    /** @param array<string, mixed> $attributes */
    private function unconfirmedUserWithCode(array $attributes = []): User
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'nouveau',
            'email' => self::EMAIL,
            'confirmationDatetime' => null,
            'lastLoginDatetime' => null,
            ...$attributes,
        ]);
        EmailVerificationCodeFactory::createOne([
            'user' => $user,
            'hashedCode' => self::getContainer()->get(PasswordHasherFactoryInterface::class)->getPasswordHasher(User::class)->hash(self::CODE),
        ]);

        return $user;
    }

    private function cookieFor(User $user): string
    {
        return (string) self::getContainer()->get(EmailConfirmationCookie::class)->createFor($user)->getValue();
    }

    private function holdCookie(string $value): void
    {
        $this->client->getCookieJar()->set(new BrowserCookie(EmailConfirmationCookie::NAME, $value, null, '/', 'musicall.test', true, true, false, Cookie::SAMESITE_STRICT));
    }

    private function confirm(string $code): void
    {
        $this->client->jsonRequest('POST', self::BASE_URL . '/api/email/verify/check', ['email' => self::EMAIL, 'code' => $code], self::LD_JSON);
    }

    private function assertConfirmedAndLoggedIn(): void
    {
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $cookies = [];
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie;
        }
        ksort($cookies);
        $this->assertSame([EmailConfirmationCookie::NAME, '__Secure-mercure_access_token', 'jwt_hp', 'jwt_s', 'refresh_token'], array_keys($cookies));
        $this->assertTrue($cookies[EmailConfirmationCookie::NAME]->isCleared(), 'It has served');
        $this->assertSame('nouveau', JwtPayload::of($cookies['jwt_hp']->getValue() . '.signature')['username']);
    }

    private function assertConfirmedWithoutSession(User $user): void
    {
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame([], $this->client->getResponse()->headers->getCookies());
        $this->assertNotNull($this->reload($user)->confirmationDatetime);
    }

    private function reload(User $user): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $reloaded = $entityManager->find(User::class, $user->id);
        $this->assertInstanceOf(User::class, $reloaded);

        return $reloaded;
    }
}
