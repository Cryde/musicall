<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Gallery;

use App\Entity\Gallery;
use App\Entity\Image\GalleryImage;
use App\Repository\GalleryImageRepository;
use App\Repository\GalleryRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\GalleryFactory;
use App\Tests\Factory\Publication\GalleryImageFactory;
use App\Tests\Factory\User\UserFactory;
use League\Flysystem\FilesystemOperator;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Liip\ImagineBundle\Model\Binary;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserGalleryImageTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    // ============ GET COLLECTION TESTS ============

    public function test_get_images_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);

        $this->client->request('GET', '/api/user/galleries/' . $gallery->id . '/images');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_get_images_success(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        GalleryImageFactory::new(['gallery' => $gallery])->create();
        GalleryImageFactory::new(['gallery' => $gallery])->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/galleries/' . $gallery->id . '/images');

        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame('/api/contexts/UserGalleryImage', $response['@context']);
        $this->assertSame('/api/user/galleries/' . $gallery->id . '/images', $response['@id']);
        $this->assertSame('Collection', $response['@type']);
        $this->assertSame(2, $response['totalItems']);
        $this->assertCount(2, $response['member']);
    }

    public function test_get_images_not_owner(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create(['username' => 'owner', 'email' => 'owner@test.com']);
        $otherUser = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $gallery = GalleryFactory::new()->create([
            'author' => $owner,
            'status' => Gallery::STATUS_DRAFT,
        ]);

        $this->client->loginUser($otherUser);
        $this->client->request('GET', '/api/user/galleries/' . $gallery->id . '/images');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu n\'es pas autorisé à accéder à cette galerie',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu n\'es pas autorisé à accéder à cette galerie',
        ]);
    }

    public function test_get_images_gallery_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/galleries/999999/images');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Galerie non trouvee',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Galerie non trouvee',
        ]);
    }

    // ============ SET COVER TESTS ============

    public function test_set_cover_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $image = GalleryImageFactory::new(['gallery' => $gallery])->create();

        $this->client->jsonRequest('PATCH', '/api/user/gallery-images/' . $image->id . '/cover', [], ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_set_cover_success(): void
    {
        $galleryRepository = self::getContainer()->get(GalleryRepository::class);
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $image1 = GalleryImageFactory::new(['gallery' => $gallery])->create();
        $image2 = GalleryImageFactory::new(['gallery' => $gallery])->create();
        $gallery->coverImage = $image1;
        \Zenstruck\Foundry\Persistence\save($gallery);

        $this->client->loginUser($user);
        $this->client->jsonRequest('PATCH', '/api/user/gallery-images/' . $image2->id . '/cover', [], ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();

        $updatedGallery = $galleryRepository->find($gallery->id);
        $this->assertEquals($image2->id, $updatedGallery->coverImage->id);

        $response = $this->getResponseAsArray();
        $this->assertSame('UserGalleryEdit', $response['@type']);
        $this->assertSame($gallery->id, $response['id']);
        $this->assertSame($image2->id, $response['cover_image_id']);
    }

    public function test_set_cover_not_owner(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create(['username' => 'owner', 'email' => 'owner@test.com']);
        $otherUser = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $gallery = GalleryFactory::new()->create([
            'author' => $owner,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $image = GalleryImageFactory::new(['gallery' => $gallery])->create();

        $this->client->loginUser($otherUser);
        $this->client->jsonRequest('PATCH', '/api/user/gallery-images/' . $image->id . '/cover', [], ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu n\'es pas autorisé à modifier cette image',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu n\'es pas autorisé à modifier cette image',
        ]);
    }

    public function test_set_cover_image_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('PATCH', '/api/user/gallery-images/999999/cover', [], ['CONTENT_TYPE' => 'application/merge-patch+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Image non trouvee',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Image non trouvee',
        ]);
    }

    // ============ DELETE IMAGE TESTS ============

    public function test_delete_image_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $image = GalleryImageFactory::new(['gallery' => $gallery])->create();

        $this->client->request('DELETE', '/api/user/gallery-images/' . $image->id);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_delete_image_success(): void
    {
        $this->client->disableReboot();
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create(['author' => $user, 'status' => Gallery::STATUS_DRAFT]);
        $image = GalleryImageFactory::new(['gallery' => $gallery, 'imageName' => 'deleted.jpg'])->create();
        GalleryImageFactory::new(['gallery' => $gallery, 'imageName' => 'kept.jpg'])->create();
        $folder = '/images/gallery/' . $gallery->id . '/';
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $filesystem->write($folder . 'deleted.jpg', 'stored');
        $filesystem->write($folder . 'kept.jpg', 'stored');
        $cacheManager = self::getContainer()->get(CacheManager::class);
        $cacheManager->store(new Binary('resized', 'image/jpeg', 'jpeg'), $folder . 'deleted.jpg', 'gallery_image_filter_medium');

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/gallery-images/' . $image->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $remaining = self::getContainer()->get(GalleryImageRepository::class)->findAll();
        $this->assertSame(['kept.jpg'], array_map(static fn (GalleryImage $image): ?string => $image->imageName, $remaining));
        $this->assertFalse($filesystem->fileExists($folder . 'deleted.jpg'));
        $this->assertFalse($cacheManager->isStored($folder . 'deleted.jpg', 'gallery_image_filter_medium'));
        $this->assertTrue($filesystem->fileExists($folder . 'kept.jpg'));
    }

    public function test_delete_image_not_owner(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create(['username' => 'owner', 'email' => 'owner@test.com']);
        $otherUser = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $gallery = GalleryFactory::new()->create([
            'author' => $owner,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $image = GalleryImageFactory::new(['gallery' => $gallery])->create();

        $this->client->loginUser($otherUser);
        $this->client->request('DELETE', '/api/user/gallery-images/' . $image->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu n\'es pas autorisé à supprimer cette image',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu n\'es pas autorisé à supprimer cette image',
        ]);
    }

    public function test_delete_image_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/gallery-images/999999');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Image non trouvee',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Image non trouvee',
        ]);
    }

    public function test_delete_image_gallery_not_draft(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_ONLINE,
        ]);
        $image = GalleryImageFactory::new(['gallery' => $gallery])->create();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/gallery-images/' . $image->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cette galerie ne peut plus etre modifiee',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Cette galerie ne peut plus etre modifiee',
        ]);
    }

    public function test_delete_cover_image(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $image = GalleryImageFactory::new(['gallery' => $gallery])->create();
        $gallery->coverImage = $image;
        \Zenstruck\Foundry\Persistence\save($gallery);

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/gallery-images/' . $image->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu ne peux pas supprimer l\'image de couverture',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu ne peux pas supprimer l\'image de couverture',
        ]);
    }
}
