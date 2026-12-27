<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Profile;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserProfileGetTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_own_profile_success(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'profileuser',
            'email' => 'profileuser@test.com',
        ]);
        $profile = $user->profile;
        $profile->bio = 'My bio';
        $profile->location = 'Lyon, France';
        $profile->isPublic = true;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/profile');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserProfileEdit',
            '@id' => '/api/user/profile',
            '@type' => 'UserProfileEdit',
            'bio' => 'My bio',
            'location' => 'Lyon, France',
            'is_public' => true,
        ]);
    }

    /** Saved before the name rules (#1118): the form opens on the name a save would store. */
    public function test_get_own_profile_with_a_name_saved_before_the_rules(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'legacyname', 'email' => 'legacyname@test.com']);
        $user->profile->displayName = '  Mötley   Crüe ';
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/profile');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserProfileEdit',
            '@id' => '/api/user/profile',
            '@type' => 'UserProfileEdit',
            'display_name' => 'Mötley Crüe',
            'is_public' => true,
        ]);
    }

    public function test_get_own_profile_with_private_setting(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'privateprofile',
            'email' => 'privateprofile@test.com',
        ]);
        $profile = $user->profile;
        $profile->bio = 'Private bio';
        $profile->isPublic = false;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/profile');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserProfileEdit',
            '@id' => '/api/user/profile',
            '@type' => 'UserProfileEdit',
            'bio' => 'Private bio',
            'is_public' => false,
        ]);
    }
}
