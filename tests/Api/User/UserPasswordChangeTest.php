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
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\BrowserKit\Cookie as BrowserKitCookie;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserPasswordChangeTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_password_change(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com', 'token' => 'token-abc', 'resetRequestDatetime' => new \DateTime('2 minutes ago')]);

        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);

        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', [
            'password' => 'new_password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->assertNotSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        $this->assertNull($user->resetRequestDatetime);
        $this->assertNull($user->token);
    }

    /** The browser that asked for it included: every device signs in again with the new password (#1578). */
    public function test_a_reset_ends_every_session_of_the_account(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['token' => 'token-abc', 'resetRequestDatetime' => new \DateTime('2 minutes ago')]);
        $someoneElse = UserFactory::new()->create(['username' => 'someone_else', 'email' => 'someone_else@email.com']);
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'browser', 'username' => $user->username, 'family' => 'browser-family'],
            ['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family'],
            ['refreshToken' => 'old-phone', 'username' => $user->username],
            ['refreshToken' => 'someone-else', 'username' => $someoneElse->username, 'family' => 'other-family'],
        ]);
        DeviceTokenFactory::createSequence([
            ['token' => 'phone-push', 'user' => $user],
            ['token' => 'someone-else-push', 'user' => $someoneElse],
        ]);
        $this->client->getCookieJar()->set(new BrowserKitCookie('refresh_token', 'browser', null, '/', self::HTTP_HOST));

        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', [
            'password' => 'new_password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('null', $this->client->getResponse()->getContent());
        $this->assertSame(['refresh_tokens' => ['someone-else'], 'push_tokens' => ['someone-else-push']], OpenSessions::all());
    }

    public function test_after_a_reset_a_device_signs_in_again_with_the_new_password(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['token' => 'token-abc', 'resetRequestDatetime' => new \DateTime('2 minutes ago')]);
        RefreshTokenFactory::new()->create(['refreshToken' => 'phone', 'username' => $user->username, 'family' => 'phone-family']);

        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', [
            'password' => 'new_password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->jsonRequest('POST', '/api/native/token/refresh', ['refresh_token' => 'phone']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Refresh Token Not Found',
        ]);

        $this->client->jsonRequest('POST', '/api/login_check', ['username' => 'base_admin', 'password' => 'new_password']);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertResponseHasCookie('refresh_token');
    }

    /** Its access token still opens the API for the hour it lasts. A push token has no end, so none is taken. */
    public function test_after_a_reset_a_phone_signed_in_before_it_registers_for_no_push(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['token' => 'token-abc', 'resetRequestDatetime' => new \DateTime('2 minutes ago')]);
        $accessToken = self::getContainer()->get(JWTTokenManagerInterface::class)->createFromPayload($user, ['iat' => strtotime('1 minute ago')]);

        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', [
            'password' => 'new_password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->client->jsonRequest('POST', '/api/user/device-tokens', [
            'token' => str_repeat('a', 142),
            'platform' => 'android',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $accessToken]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/401',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Tu n'es pas connecté.",
            'status' => 401,
            'type' => '/errors/401',
            'description' => "Tu n'es pas connecté.",
        ]);
        $this->assertSame(['refresh_tokens' => [], 'push_tokens' => []], OpenSessions::all());
    }

    public function test_password_change_with_too_old_token(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com', 'token' => 'token-abc', 'resetRequestDatetime' => new \DateTime('17 minutes ago')]);

        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);

        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', [
            'password' => 'new_password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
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

        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        $this->assertNotNull($user->resetRequestDatetime);
        $this->assertNotNull($user->token);
    }

    public function test_password_change_with_weak_password(): void
    {
        $this->client->jsonRequest('POST', '/api/users/reset-password/not-found', [
            'password' => 'pas',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/9ff3fdc4-b214-49db-8718-39c315e33d45',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'password',
                    'message' => 'Minimum 8 caractères',
                    'code' => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ]
            ],
            'detail' => 'password: Minimum 8 caractères',
            'description' => 'password: Minimum 8 caractères',
            'type' => '/validation_errors/9ff3fdc4-b214-49db-8718-39c315e33d45',
            'title' => 'An error occurred',
        ]);
    }

    public function test_password_change_with_invalid_token(): void
    {
        $this->client->jsonRequest('POST', '/api/users/reset-password/not-found', [
            'password' => 'password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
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
}
