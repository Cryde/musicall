<?php

declare(strict_types=1);

namespace App\Tests\Api\User;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserUsernameAvailabilityTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_username_available(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('GET', '/api/users/username-availability/available_username', [], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UsernameAvailability',
            '@id' => '/api/users/username-availability/available_username',
            '@type' => 'UsernameAvailability',
            'username' => 'available_username',
            'available' => true,
        ]);
    }

    public function test_username_not_available(): void
    {
        UserFactory::new()->create(['username' => 'taken_username']);
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('GET', '/api/users/username-availability/taken_username', [], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UsernameAvailability',
            '@id' => '/api/users/username-availability/taken_username',
            '@type' => 'UsernameAvailability',
            'username' => 'taken_username',
            'available' => false,
        ]);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function usernamesARenameJudges(): iterable
    {
        yield 'their own, in another case' => ['Old_Name', true];
        yield 'their own, unchanged' => ['old_name', false];
        yield 'the one of another member, in another case' => ['Taken_Username', false];
        yield 'a reserved one' => ['MusicAll', false];
        yield 'a reserved one, in another case' => ['musicall', false];
    }

    #[DataProvider('usernamesARenameJudges')]
    public function test_the_check_says_what_a_rename_would(string $username, bool $available): void
    {
        UserFactory::new()->create(['username' => 'taken_username']);
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'old_name']);

        $this->client->loginUser($user);
        $this->client->jsonRequest('GET', '/api/users/username-availability/' . $username, [], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UsernameAvailability',
            '@id' => '/api/users/username-availability/' . $username,
            '@type' => 'UsernameAvailability',
            'username' => $username,
            'available' => $available,
        ]);
    }

    public function test_username_availability_not_logged(): void
    {
        $this->client->jsonRequest('GET', '/api/users/username-availability/some_username', [], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
