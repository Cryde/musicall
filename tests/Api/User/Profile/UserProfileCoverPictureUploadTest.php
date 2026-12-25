<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Profile;

use App\Entity\Image\UserProfileCoverPicture;
use App\Entity\User;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Liip\ImagineBundle\Model\Binary;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class UserProfileCoverPictureUploadTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private string $uploadPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploadPath = (string) tempnam(sys_get_temp_dir(), 'profile_cover_test_');
        imagepng(imagecreatetruecolor(800, 200), $this->uploadPath);
    }

    protected function tearDown(): void
    {
        if (is_file($this->uploadPath)) {
            unlink($this->uploadPath);
        }
        parent::tearDown();
    }

    public function test_a_member_uploads_their_first_cover(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->upload();

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserProfileCoverPictureUpload',
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'UserProfileCoverPictureUpload',
            'image_file' => 'data:image/png;base64,' . base64_encode((string) file_get_contents($this->uploadPath)),
        ]);
        $cover = $this->onlyCover();
        $this->assertSame($cover->id, $cover->profile?->coverPicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/cover/' . $cover->imageName));
    }

    public function test_a_new_cover_replaces_the_old_one_and_its_resized_copies(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithCover('replaced-cover.jpg');
        $cacheManager = self::getContainer()->get(CacheManager::class);
        $cacheManager->store(new Binary('resized', 'image/jpeg', 'jpeg'), '/images/user/cover/replaced-cover.jpg', 'user_cover_picture');

        $this->client->loginUser($user);
        $this->upload();

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserProfileCoverPictureUpload',
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'UserProfileCoverPictureUpload',
            'image_file' => 'data:image/png;base64,' . base64_encode((string) file_get_contents($this->uploadPath)),
        ]);
        $cover = $this->onlyCover();
        $this->assertSame($cover->id, $cover->profile?->coverPicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/cover/' . $cover->imageName));
        $this->assertFalse($storage->fileExists('/images/user/cover/replaced-cover.jpg'));
        $this->assertFalse($cacheManager->isStored('/images/user/cover/replaced-cover.jpg', 'user_cover_picture'));
    }

    public function test_a_cover_the_storage_refuses_leaves_the_old_one(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithCover('kept-cover.jpg');
        $storage->refusesWrites = true;

        $this->client->loginUser($user);
        $this->upload();

        $this->assertResponseStatusCodeSame(Response::HTTP_INTERNAL_SERVER_ERROR);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/500',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Internal Server Error',
            'status' => 500,
            'type' => '/errors/500',
            'description' => 'Internal Server Error',
        ]);
        $cover = $this->onlyCover();
        $this->assertSame('kept-cover.jpg', $cover->imageName);
        $this->assertSame($cover->id, $cover->profile?->coverPicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/cover/kept-cover.jpg'));
    }

    /** The state two overlapping uploads used to leave a profile in. */
    public function test_a_member_with_a_cover_their_profile_does_not_point_at_can_upload_another_one(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithCover('left-behind.jpg');
        $user->profile->coverPicture = null;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($user);
        $this->upload();

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserProfileCoverPictureUpload',
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'UserProfileCoverPictureUpload',
            'image_file' => 'data:image/png;base64,' . base64_encode((string) file_get_contents($this->uploadPath)),
        ]);
        $cover = $this->onlyCover();
        $this->assertSame($cover->id, $cover->profile?->coverPicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/cover/' . $cover->imageName));
        $this->assertFalse($storage->fileExists('/images/user/cover/left-behind.jpg'));
    }

    public function test_a_deleted_cover_leaves_the_storage(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithCover('deleted-cover.jpg');

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/profile/cover-picture');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(UserProfileCoverPicture::class)->count());
        $this->assertFalse($storage->fileExists('/images/user/cover/deleted-cover.jpg'));
    }

    public function test_a_visitor_cannot_upload_a_cover(): void
    {
        $this->upload();

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals(['code' => 401, 'message' => 'JWT Token not found']);
    }

    private function upload(): void
    {
        $this->client->request('POST', '/api/user/profile/cover-picture', [], ['imageFile' => new UploadedFile($this->uploadPath, 'cover.png', 'image/png', null, true)], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);
    }

    private function memberWithCover(string $imageName): User
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $cover = new UserProfileCoverPicture();
        $cover->imageName = $imageName;
        $cover->imageSize = 6;
        $cover->profile = $user->profile;
        $user->profile->coverPicture = $cover;
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get('oneup_flysystem.musicall_filesystem')->write('/images/user/cover/' . $imageName, 'stored');

        return $user;
    }

    /** Read afresh, through a new manager when the request has closed its own. */
    private function onlyCover(): UserProfileCoverPicture
    {
        $entityManager = self::getContainer()->get('doctrine')->resetManager();
        $covers = $entityManager->getRepository(UserProfileCoverPicture::class)->findAll();
        $this->assertCount(1, $covers);

        return $covers[0];
    }
}
