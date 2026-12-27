<?php

declare(strict_types=1);

namespace App\Tests\Api\User;

use App\Entity\User;
use App\Security\EmailConfirmation\EmailConfirmationCookie;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserFactory;
use App\Tests\SessionCookies;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\PhpUnit\Attribute\TimeSensitive;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\Policy\SlidingWindowLimiter;
use Symfony\Component\Security\Http\EventListener\LoginThrottlingListener;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserLoginTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_login(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'password',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertResponseHasCookie('jwt_hp');
        $this->assertResponseHasCookie('jwt_s');
        $this->assertResponseHasCookie('refresh_token');
        // The reference set: OAuthWebSignInTest and UserChangeUsernameTest expect the same (#1027).
        $this->assertSame([
            'jwt_hp' => ['expires' => 'now + token_ttl', 'path' => '/', 'domain' => null, 'secure' => true, 'httpOnly' => false, 'sameSite' => 'strict', 'partitioned' => false],
            'jwt_s' => ['expires' => 'session', 'path' => '/', 'domain' => null, 'secure' => true, 'httpOnly' => true, 'sameSite' => 'strict', 'partitioned' => false],
            'refresh_token' => ['expires' => 'now + refresh_ttl', 'path' => '/', 'domain' => null, 'secure' => true, 'httpOnly' => true, 'sameSite' => 'lax', 'partitioned' => false],
        ], SessionCookies::describe($this->client->getResponse()->headers->getCookies(), self::getContainer()));
    }

    /** A real login still advances it, unlike a token refresh (#1024, NativeTokenRefreshTest). */
    public function test_a_login_stamps_the_last_login(): void
    {
        self::mockTime('2026-08-02 10:00:00');
        $user1 = UserFactory::new()->asBaseUser()->create(['lastLoginDatetime' => new \DateTimeImmutable('2026-08-01 10:00:00')]);

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'password',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $this->assertEquals(new \DateTimeImmutable('2026-08-02 10:00:00'), $entityManager->find(User::class, $user1->id)->lastLoginDatetime);
    }

    public function test_login_unverified_user_with_bad_password_returns_generic_error(): void
    {
        // Anti-enumeration: a wrong password must look identical whether or not the
        // account exists / is verified. account_not_verified is only revealed AFTER
        // a correct password (see the test below), so a wrong-password probe cannot
        // detect an unverified account nor resolve its email.
        $user1 = UserFactory::new()->asBaseUser()->create(['confirmationDatetime' => null]);

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'bad',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Identifiants invalides.',
        ]);
        $this->assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    public function test_login_unverified_user_with_correct_password_returns_account_not_verified(): void
    {
        // Only the account owner (correct password) learns the unverified status and
        // the email, so the frontend can route them to the verification flow.
        self::mockTime('2026-12-26 10:00:00');
        $user1 = UserFactory::new()->asBaseUser()->create(['confirmationDatetime' => null]);

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'password',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'account_not_verified',
            'email' => $user1->email,
        ]);
        // Confirming the email from this browser then logs them in (#1616).
        $this->assertEquals(
            [self::getContainer()->get(EmailConfirmationCookie::class)->createFor($user1)],
            $this->client->getResponse()->headers->getCookies(),
        );
    }

    public function test_login_of_a_suspended_account_is_refused(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['suspensionDatetime' => new \DateTimeImmutable('2026-09-01')]);

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'password',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertResponseNotHasCookie('refresh_token');
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'account_suspended',
        ]);
    }

    /** A suspended account with a wrong password learns nothing more than anyone else. */
    public function test_login_of_a_suspended_account_with_a_bad_password_is_the_generic_error(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['suspensionDatetime' => new \DateTimeImmutable('2026-09-01')]);

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'bad',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Identifiants invalides.',
        ]);
    }

    public function test_login_with_bad_password(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'bad',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Identifiants invalides.',
        ]);
    }

    /** The firewall answers before the request's locale is set (#1622). */
    public function test_a_bad_password_is_refused_in_the_language_of_the_page(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'bad',
        ], ['HTTP_X_LOCALE' => 'en']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Invalid credentials.',
        ]);
    }

    /** The mobile app sends no X-Locale, and keeps the sentence it has always had. */
    public function test_a_bad_password_stays_in_french_without_a_page_language(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();

        $this->client->jsonRequest('POST', '/api/native/login_check', [
            'username' => $user1->username,
            'password' => 'bad',
        ], ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Identifiants invalides.',
        ]);
    }

    /** NativeLoginThrottlingTest says why the budget is spent through the service. */
    #[TimeSensitive(SlidingWindowLimiter::class)]
    #[TimeSensitive(LoginThrottlingListener::class)]
    public function test_too_many_attempts_are_refused_in_the_language_of_the_page(): void
    {
        ClockMock::withClockMock(strtotime('2026-12-27 10:00:00'));
        $user1 = UserFactory::new()->asBaseUser()->create();
        $attempt = Request::create('/api/login_check', 'POST');
        $attempt->attributes->set(SecurityRequestAttributes::LAST_USERNAME, $user1->username);
        $limiter = self::getContainer()->get('security.login_throttling.login.limiter');
        for ($i = 0; $i < 5; ++$i) {
            $limiter->consume($attempt);
        }

        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => $user1->username,
            'password' => 'password',
        ], ['HTTP_X_LOCALE' => 'en']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Too many failed login attempts, please try again in 1 minute.',
        ]);
    }

    public function test_login_with_non_existing_credentials(): void
    {
        $this->client->jsonRequest('POST', '/api/login_check', [
            'username' => 'bad',
            'password' => 'bad',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'Identifiants invalides.',
        ]);
    }

    public function test_login_with_no_json(): void
    {
        $this->client->jsonRequest('POST', '/api/login_check');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            'type' => 'https://tools.ietf.org/html/rfc2616#section-10',
            'title' => 'An error occurred',
            'status' => 400,
            'detail' => 'Bad Request',
        ]);
    }
}
