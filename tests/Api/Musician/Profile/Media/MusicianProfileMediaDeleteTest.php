<?php

declare(strict_types=1);

namespace App\Tests\Api\Musician\Profile\Media;

use App\Entity\Musician\MusicianProfileMedia;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Musician\MusicianProfileFactory;
use App\Tests\Factory\Musician\MusicianProfileMediaFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class MusicianProfileMediaDeleteTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_delete_media_success(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'musicianuser',
            'email' => 'musicianuser@test.com',
        ]);

        $musicianProfile = MusicianProfileFactory::new()->create([
            'user' => $user,
        ]);

        $user->musicianProfile = $musicianProfile;
        \Zenstruck\Foundry\Persistence\save($user);

        $media = MusicianProfileMediaFactory::new()->create([
            'musicianProfile' => $musicianProfile,
            'title' => 'Media to delete',
        ]);

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/musician-profile/media/' . $media->id);

        $this->assertResponseIsSuccessful();
    }

    public function test_the_thumbnail_goes_with_its_media(): void
    {
        $this->client->disableReboot();
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $user = UserFactory::new()->asBaseUser()->create();
        $musicianProfile = MusicianProfileFactory::new()->create(['user' => $user]);
        $media = MusicianProfileMediaFactory::new()->create(['musicianProfile' => $musicianProfile, 'position' => 0, 'thumbnailImageName' => 'deleted.jpg']);
        MusicianProfileMediaFactory::new()->create(['musicianProfile' => $musicianProfile, 'position' => 1, 'thumbnailImageName' => 'kept.jpg']);
        $filesystem->write('/images/musician/media/deleted.jpg', 'stored');
        $filesystem->write('/images/musician/media/kept.jpg', 'stored');
        $mediaId = $media->id;
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/musician-profile/media/' . $mediaId);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(1, $entityManager->getRepository(MusicianProfileMedia::class)->count());
        $this->assertFalse($filesystem->fileExists('/images/musician/media/deleted.jpg'));
        $this->assertTrue($filesystem->fileExists('/images/musician/media/kept.jpg'));
    }

    public function test_delete_media_not_owned(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create([
            'username' => 'user1',
            'email' => 'user1@test.com',
        ]);

        $user2 = UserFactory::new()->asBaseUser()->create([
            'username' => 'user2',
            'email' => 'user2@test.com',
        ]);

        $musicianProfile1 = MusicianProfileFactory::new()->create(['user' => $user1]);
        $musicianProfile2 = MusicianProfileFactory::new()->create(['user' => $user2]);

        $user1->musicianProfile = $musicianProfile1;
        \Zenstruck\Foundry\Persistence\save($user1);
        $user2->musicianProfile = $musicianProfile2;
        \Zenstruck\Foundry\Persistence\save($user2);

        $media = MusicianProfileMediaFactory::new()->create([
            'musicianProfile' => $musicianProfile1,
            'title' => 'User1 Media',
        ]);

        // Login as user2 and try to delete user1's media
        $this->client->loginUser($user2);
        $this->client->request('DELETE', '/api/user/musician-profile/media/' . $media->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu ne peux pas accéder à ce média',
            'description' => 'Tu ne peux pas accéder à ce média',
            'status' => 403,
            'type' => '/errors/403',
        ]);
    }

    public function test_delete_media_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create([
            'username' => 'musicianuser',
            'email' => 'musicianuser@test.com',
        ]);

        $musicianProfile = MusicianProfileFactory::new()->create([
            'user' => $user,
        ]);

        $user->musicianProfile = $musicianProfile;
        \Zenstruck\Foundry\Persistence\save($user);

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/musician-profile/media/00000000-0000-0000-0000-000000000000');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Média non trouvé',
            'description' => 'Média non trouvé',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }

    public function test_delete_media_requires_authentication(): void
    {
        $this->client->request('DELETE', '/api/user/musician-profile/media/00000000-0000-0000-0000-000000000000');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_delete_media_without_musician_profile(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create([
            'username' => 'userwithprofile',
            'email' => 'userwithprofile@test.com',
        ]);

        $user2 = UserFactory::new()->asBaseUser()->create([
            'username' => 'userwithoutprofile',
            'email' => 'userwithoutprofile@test.com',
        ]);

        $musicianProfile1 = MusicianProfileFactory::new()->create(['user' => $user1]);
        $user1->musicianProfile = $musicianProfile1;
        \Zenstruck\Foundry\Persistence\save($user1);

        $media = MusicianProfileMediaFactory::new()->create([
            'musicianProfile' => $musicianProfile1,
        ]);

        // Login as user2 who has no musician profile
        $this->client->loginUser($user2);
        $this->client->request('DELETE', '/api/user/musician-profile/media/' . $media->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Profil musicien non trouvé',
            'description' => 'Profil musicien non trouvé',
            'status' => 404,
            'type' => '/errors/404',
        ]);
    }
}
