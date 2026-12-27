<?php

declare(strict_types=1);

namespace App\Tests\Api\User;

use App\Entity\User;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserPasswordChangeTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_password_change_until_the_last_second_of_the_link(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com', 'token' => 'token-abc', 'resetRequestDatetime' => new \DateTimeImmutable('2026-06-15 09:45:01')]);

        $this->assertSame(UserFactory::DEFAULT_PASSWORD, $user->password);

        $this->client->jsonRequest('POST', '/api/users/reset-password/token-abc', [
            'password' => 'new_password',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->assertNotSame(UserFactory::DEFAULT_PASSWORD, $user->password);
        $this->assertNull($user->resetRequestDatetime);
        $this->assertNull($user->token);
    }

    /** @return iterable<string, array{string}> */
    public static function resetRequestsTooOld(): iterable
    {
        yield 'exactly 15 minutes' => ['2026-06-15 09:45:00'];
        yield 'a second more' => ['2026-06-15 09:44:59'];
    }

    #[DataProvider('resetRequestsTooOld')]
    public function test_password_change_with_too_old_token(string $requestedAt): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'base_user_1', 'email' => 'base_user1@email.com', 'token' => 'token-abc', 'resetRequestDatetime' => new \DateTimeImmutable($requestedAt)]);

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
        $this->assertEquals(new \DateTimeImmutable($requestedAt), $user->resetRequestDatetime);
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
