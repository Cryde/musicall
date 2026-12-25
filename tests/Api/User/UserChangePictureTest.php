<?php

namespace App\Tests\Api\User;

use App\Entity\Image\UserProfilePicture;
use App\Entity\User;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\User\UserFactory;
use App\Tests\Factory\User\UserProfilePictureFactory;
use Doctrine\ORM\EntityManagerInterface;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Liip\ImagineBundle\Model\Binary;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class UserChangePictureTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_change_picture(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();
        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');

        $this->assertNull($user1->profilePicture);

        $this->client->loginUser($user1);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ], );
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertNotNull($user1->profilePicture);
    }

    public function test_change_picture_too_big(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();
        $file = new UploadedFile(__DIR__ . '/fixtures/image-too-big.jpg', 'image-too-big.jpg');

        $this->client->loginUser($user1);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ], );
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/7f87163d-878f-47f5-99ba-a8eb723a1ab2',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'description' => 'image_file: La largeur de l\'image est trop grande (4100px). La largeur maximale autorisée est de 4000px.',
            'detail' => 'image_file: La largeur de l\'image est trop grande (4100px). La largeur maximale autorisée est de 4000px.',
            'status' => 422,
            'type' => '/validation_errors/7f87163d-878f-47f5-99ba-a8eb723a1ab2',
            '@context' => '/api/contexts/ConstraintViolation',
            'violations' => [
                [
                    'propertyPath' => 'image_file',
                    'message' => 'La largeur de l\'image est trop grande (4100px). La largeur maximale autorisée est de 4000px.',
                    'code' => '7f87163d-878f-47f5-99ba-a8eb723a1ab2',
                ]
            ]
        ]);
    }

    public function test_change_picture_too_small(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();
        $file = new UploadedFile(__DIR__ . '/fixtures/image-too-small.jpeg', 'image-too-small.jpeg');

        $this->client->loginUser($user1);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ], );
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/9afbd561-4f90-4a27-be62-1780fc43604a',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'description' => 'image_file: La largeur de l\'image est trop petite (200px). La largeur minimale attendue est de 450px.',
            'detail' => 'image_file: La largeur de l\'image est trop petite (200px). La largeur minimale attendue est de 450px.',
            'status' => 422,
            'type' => '/validation_errors/9afbd561-4f90-4a27-be62-1780fc43604a',
            '@context' => '/api/contexts/ConstraintViolation',
            'violations' => [
                [
                    'propertyPath' => 'image_file',
                    'message' => 'La largeur de l\'image est trop petite (200px). La largeur minimale attendue est de 450px.',
                    'code' => '9afbd561-4f90-4a27-be62-1780fc43604a',
                ]
            ]
        ]);
    }

    public function test_change_picture_not_logged(): void
    {
        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');
        $this->client->request('POST', '/api/user_profile_pictures', [], ['file' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ], );
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_change_picture_rejects_svg(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();
        $file = new UploadedFile(__DIR__ . '/fixtures/image-svg.svg', 'image-svg.svg');

        $this->client->loginUser($user1);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ], );
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@id' => '/api/validation_errors/744f00bc-4389-4c74-92de-9a43cde55534',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'description' => 'image_file: Le format de l\'image n\'est pas autorisé. Formats acceptés : JPEG, PNG, GIF, WebP.',
            'detail' => 'image_file: Le format de l\'image n\'est pas autorisé. Formats acceptés : JPEG, PNG, GIF, WebP.',
            'status' => 422,
            'type' => '/validation_errors/744f00bc-4389-4c74-92de-9a43cde55534',
            '@context' => '/api/contexts/ConstraintViolation',
            'violations' => [
                [
                    'propertyPath' => 'image_file',
                    'message' => 'Le format de l\'image n\'est pas autorisé. Formats acceptés : JPEG, PNG, GIF, WebP.',
                    'code' => '744f00bc-4389-4c74-92de-9a43cde55534',
                ]
            ]
        ]);
    }

    public function test_a_new_picture_replaces_the_old_one_and_its_resized_copies(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithPicture('replaced-picture.jpg');
        $cacheManager = self::getContainer()->get(CacheManager::class);
        $cacheManager->store(new Binary('resized', 'image/jpeg', 'jpeg'), '/images/user/profile/replaced-picture.jpg', 'user_profile_picture_small');

        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg')], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $picture = $this->onlyPicture();
        $this->assertJsonEquals([
            'small' => 'http://musicall.test/media/cache/resolve/user_profile_picture_small/images/user/profile/' . $picture->imageName,
        ]);
        $this->assertSame($picture->id, $picture->user?->profilePicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/profile/' . $picture->imageName));
        $this->assertFalse($storage->fileExists('/images/user/profile/replaced-picture.jpg'));
        $this->assertFalse($cacheManager->isStored('/images/user/profile/replaced-picture.jpg', 'user_profile_picture_small'));
    }

    public function test_a_picture_the_storage_refuses_leaves_the_old_one(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithPicture('kept-picture.jpg');
        $storage->refusesWrites = true;

        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg')], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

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
        $picture = $this->onlyPicture();
        $this->assertSame('kept-picture.jpg', $picture->imageName);
        $this->assertSame($picture->id, $picture->user?->profilePicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/profile/kept-picture.jpg'));
    }

    /** The state two overlapping uploads used to leave a member in. */
    public function test_a_member_with_a_picture_they_do_not_point_at_can_upload_another_one(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $user = $this->memberWithPicture('left-behind.jpg');
        $user->profilePicture = null;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user_profile_pictures', [], ['imageFile' => new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg')], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $picture = $this->onlyPicture();
        $this->assertJsonEquals([
            'small' => 'http://musicall.test/media/cache/resolve/user_profile_picture_small/images/user/profile/' . $picture->imageName,
        ]);
        $this->assertSame($picture->id, $picture->user?->profilePicture?->id);
        $this->assertTrue($storage->fileExists('/images/user/profile/' . $picture->imageName));
        $this->assertFalse($storage->fileExists('/images/user/profile/left-behind.jpg'));
    }

    private function memberWithPicture(string $imageName): User
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $user->profilePicture = UserProfilePictureFactory::new()->create(['user' => $user, 'imageName' => $imageName]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get('oneup_flysystem.musicall_filesystem')->write('/images/user/profile/' . $imageName, 'stored');

        return $user;
    }

    /** Read afresh, through a new manager when the request has closed its own. */
    private function onlyPicture(): UserProfilePicture
    {
        $entityManager = self::getContainer()->get('doctrine')->resetManager();
        $pictures = $entityManager->getRepository(UserProfilePicture::class)->findAll();
        $this->assertCount(1, $pictures);

        return $pictures[0];
    }
}
