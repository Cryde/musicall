<?php

namespace App\Tests\Api\User;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserBlockFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserSearchTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_users_search(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'test1', 'email' => 'base_user1@email.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'test2', 'email' => 'base_user2@email.com']);
        UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'base_user3@email.com']);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/users/search?search=test');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserSearch',
            '@id' => '/api/users/search',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/user_searches/' . $user1->id,
                    '@type' => 'UserSearch',
                    'id' =>$user1->id,
                    'username' => 'test1',
                ],
                [
                    '@id' => '/api/user_searches/' .$user2->id,
                    '@type' => 'UserSearch',
                    'id' => $user2->id,
                    'username' => 'test2',
                ],
            ],
            'view' => [
                '@id' => '/api/users/search?search=test',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }


    public function test_users_search_excludes_deleted_accounts(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'test1', 'email' => 'base_user1@email.com']);
        UserFactory::new()->asBaseUser()->create([
            'username' => 'test_deleted',
            'email' => 'deleted@email.com',
            'deletionDatetime' => new \DateTimeImmutable(),
        ]);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/users/search?search=test');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserSearch',
            '@id' => '/api/users/search',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/user_searches/' . $user1->id,
                    '@type' => 'UserSearch',
                    'id' => $user1->id,
                    'username' => 'test1',
                ],
            ],
            'view' => [
                '@id' => '/api/users/search?search=test',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_users_search_leaves_out_users_blocked_either_way(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'test1', 'email' => 'base_user1@email.com']);
        $blockedByMe = UserFactory::new()->asBaseUser()->create(['username' => 'test_blocked', 'email' => 'blocked@email.com']);
        $blockingMe = UserFactory::new()->asBaseUser()->create(['username' => 'test_blocker', 'email' => 'blocker@email.com']);
        UserBlockFactory::new()->create(['blocker' => $user1, 'blocked' => $blockedByMe]);
        UserBlockFactory::new()->create(['blocker' => $blockingMe, 'blocked' => $user1]);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/users/search?search=test');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserSearch',
            '@id' => '/api/users/search',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/user_searches/' . $user1->id,
                    '@type' => 'UserSearch',
                    'id' => $user1->id,
                    'username' => 'test1',
                ],
            ],
            'view' => [
                '@id' => '/api/users/search?search=test',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_users_search_with_invalid_search(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();
        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/users/search?search=te');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/9ff3fdc4-b214-49db-8718-39c315e33d45',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'search',
                    'message' => 'Cette chaîne est trop courte. Elle doit contenir au minimum 3 caractères.',
                    'code' => '9ff3fdc4-b214-49db-8718-39c315e33d45',
                ]
            ],
            'detail' => 'search: Cette chaîne est trop courte. Elle doit contenir au minimum 3 caractères.',
            'description' => 'search: Cette chaîne est trop courte. Elle doit contenir au minimum 3 caractères.',
            'type' => '/validation_errors/9ff3fdc4-b214-49db-8718-39c315e33d45',
            'title' => 'An error occurred',
        ]);
    }

    public function test_users_search_without_a_term(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', '/api/users/search');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/ad32d13f-c3d4-423b-909a-857b961eb720',
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                [
                    'propertyPath' => 'search',
                    'message' => 'Saisis un terme de recherche',
                    'code' => 'ad32d13f-c3d4-423b-909a-857b961eb720',
                ],
            ],
            'detail' => 'search: Saisis un terme de recherche',
            'description' => 'search: Saisis un terme de recherche',
            'type' => '/validation_errors/ad32d13f-c3d4-423b-909a-857b961eb720',
            'title' => 'An error occurred',
        ]);
    }

    public function test_search_not_logged(): void
    {
        $this->client->request('GET', '/api/users/search?search=test');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code'    => 401,
            'message' => 'JWT Token not found',
        ]);
    }
}
