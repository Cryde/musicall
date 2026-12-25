<?php

declare(strict_types=1);

namespace App\Tests\Api\User;

use App\Entity\User;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\DeviceTokenFactory;
use App\Tests\Factory\User\RefreshTokenFactory;
use App\Tests\Factory\User\UserFactory;
use App\Tests\OpenSessions;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie as BrowserKitCookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\LimiterInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * Covers POST /users/change_password (the authenticated ChangePassword resource).
 * NB: the similarly named UserPasswordChangeTest covers the *reset*-password flow.
 */
#[ResetDatabase]
class UserChangePasswordTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const array LD_JSON = ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'];

    public function test_change_password_success(): void
    {
        // asBaseUser() sets the password to UserFactory::DEFAULT_PASSWORD ('password').
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'oldPassword' => 'password',
            'newPassword' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertNotSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        // One try of the ten, though the password was right.
        $this->assertSame(9, $this->currentPasswordTries($user)->consume(0)->getRemainingTokens());
    }

    /** The web sends its refresh token as a cookie: that browser stays signed in, everything else goes (#1578). */
    public function test_a_change_on_the_web_ends_every_session_but_the_browsers(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $someoneElse = UserFactory::new()->create(['username' => 'someone_else', 'email' => 'someone_else@email.com']);
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'browser', 'username' => $user->username, 'family' => 'browser-family'],
            ['refreshToken' => 'browser-other-tab', 'username' => $user->username, 'family' => 'browser-family'],
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family'],
            ['refreshToken' => 'old-phone', 'username' => $user->username],
            ['refreshToken' => 'someone-else', 'username' => $someoneElse->username, 'family' => 'other-family'],
        ]);
        DeviceTokenFactory::createSequence([
            ['token' => 'phone-push', 'user' => $user],
            ['token' => 'someone-else-push', 'user' => $someoneElse],
        ]);
        $this->sendRefreshTokenCookie('browser');

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame([
            'refresh_tokens' => ['browser', 'browser-other-tab', 'someone-else'],
            'push_tokens' => ['someone-else-push'],
        ], OpenSessions::all());
        $this->assertInstanceOf(\DateTimeImmutable::class, $user->sessionsEndedDatetime);
    }

    public function test_after_a_change_on_the_web_only_the_browser_still_refreshes(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'browser', 'username' => $user->username, 'family' => 'browser-family'],
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family'],
        ]);
        $this->sendRefreshTokenCookie('browser');
        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->getCookieJar()->clear();
        $this->client->jsonRequest('POST', '/api/native/token/refresh', ['refresh_token' => 'phone']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Refresh Token Not Found',
        ]);

        $this->sendRefreshTokenCookie('browser');
        $this->client->request('POST', '/api/token/refresh');
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertResponseHasCookie('refresh_token');
    }

    /** What the installed app builds send: the two passwords and no refresh token. */
    public function test_a_change_without_a_refresh_token_in_the_request_ends_every_session(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'browser', 'username' => $user->username, 'family' => 'browser-family'],
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family'],
            ['refreshToken' => 'old-phone', 'username' => $user->username],
        ]);
        DeviceTokenFactory::new()->create(['user' => $user]);

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertNotSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        $this->assertSame(['refresh_tokens' => [], 'push_tokens' => []], OpenSessions::all());
    }

    /** For an app build that will send it. */
    public function test_a_refresh_token_in_the_body_keeps_its_session(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'browser', 'username' => $user->username, 'family' => 'browser-family'],
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family'],
        ]);

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
            'refresh_token' => 'phone',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame(['refresh_tokens' => ['phone'], 'push_tokens' => []], OpenSessions::all());
    }

    /** The two tokens share a family here, so only the check on the account tells them apart. */
    public function test_a_refresh_token_of_another_account_keeps_no_session(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $someoneElse = UserFactory::new()->create(['username' => 'someone_else', 'email' => 'someone_else@email.com']);
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'same-family'],
            ['refreshToken' => 'someone-else', 'username' => $someoneElse->username, 'family' => 'same-family'],
        ]);
        $this->sendRefreshTokenCookie('someone-else');

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame(['refresh_tokens' => ['someone-else'], 'push_tokens' => []], OpenSessions::all());
    }

    public function test_a_refresh_token_without_a_family_keeps_only_itself(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'browser', 'username' => $user->username],
            ['refreshToken' => 'old-phone', 'username' => $user->username],
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family'],
        ]);
        $this->sendRefreshTokenCookie('browser');

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame(['refresh_tokens' => ['browser'], 'push_tokens' => []], OpenSessions::all());
    }

    /** With or without a session kept, a reset link asked for before the change is void. */
    #[DataProvider('refreshTokensOfTheRequest')]
    public function test_a_reset_link_asked_for_before_the_change_no_longer_works(?string $refreshToken): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['token' => 'token-abc', 'resetRequestDatetime' => new \DateTime('2 minutes ago')]);
        RefreshTokenFactory::new()->create(['refreshToken' => 'browser', 'username' => $user->username, 'family' => 'browser-family']);
        if ($refreshToken !== null) {
            $this->sendRefreshTokenCookie($refreshToken);
        }
        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->getCookieJar()->clear();
        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', ['password' => 'another_password'], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'status' => 404,
            'detail' => 'Le token n\'est pas valide ou a expiré.',
            'description' => 'Le token n\'est pas valide ou a expiré.',
            'type' => '/errors/404',
            'title' => 'An error occurred',
        ]);
    }

    /** @return iterable<string, array{?string}> */
    public static function refreshTokensOfTheRequest(): iterable
    {
        yield 'the browser stays signed in' => ['browser'];
        yield 'every session ends' => [null];
    }

    /** Ten tries an hour, right or wrong, shared with the account deletion (#1578). */
    public function test_past_the_limit_even_the_right_current_password_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        RefreshTokenFactory::new()->create(['refreshToken' => 'phone', 'username' => $user->username]);
        $this->currentPasswordTries($user)->consume(10);

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'old_password' => 'password',
            'new_password' => 'new_password_123',
        ], self::LD_JSON);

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
        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        $this->assertSame(['refresh_tokens' => ['phone'], 'push_tokens' => []], OpenSessions::all());
    }

    public function test_change_password_not_authenticated_returns_401(): void
    {
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'oldPassword' => 'password',
            'newPassword' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_change_password_with_wrong_old_password_returns_422(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'oldPassword' => 'wrong-current-password',
            'newPassword' => 'new_password_123',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/2d2a8bb4-ddc8-45e4-9b0f-8670d3a3e290',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => "old_password: L'ancien mot de passe est invalide",
            'status' => 422,
            'type' => '/validation_errors/2d2a8bb4-ddc8-45e4-9b0f-8670d3a3e290',
            'description' => "old_password: L'ancien mot de passe est invalide",
            'violations' => [
                [
                    'propertyPath' => 'old_password',
                    'message' => "L'ancien mot de passe est invalide",
                    'code' => '2d2a8bb4-ddc8-45e4-9b0f-8670d3a3e290',
                ],
            ],
        ]);

        // Password is unchanged, and the try counted.
        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        $this->assertSame(9, $this->currentPasswordTries($user)->consume(0)->getRemainingTokens());
    }

    public function test_change_password_with_too_short_new_password_returns_422(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/users/change_password', [
            'oldPassword' => 'password',
            'newPassword' => 'short',
        ], self::LD_JSON);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/9ff3fdc4-b214-49db-8718-39c315e33d45',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'new_password: Le mot de passe doit contenir au moins 8 caractères.',
            'status' => 422,
            'type' => '/validation_errors/9ff3fdc4-b214-49db-8718-39c315e33d45',
            'description' => 'new_password: Le mot de passe doit contenir au moins 8 caractères.',
            'violations' => [
                [
                    'propertyPath' => 'new_password',
                    'message' => 'Le mot de passe doit contenir au moins 8 caractères.',
                    'code' => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ],
            ],
        ]);

        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);
    }

    /** Not Secure, or the test client would not send it back over plain HTTP. */
    private function sendRefreshTokenCookie(string $refreshToken): void
    {
        $this->client->getCookieJar()->set(new BrowserKitCookie('refresh_token', $refreshToken, null, '/', self::HTTP_HOST));
    }

    private function currentPasswordTries(User $user): LimiterInterface
    {
        return self::getContainer()->get('limiter.current_password_check')->create($user->id);
    }
}
