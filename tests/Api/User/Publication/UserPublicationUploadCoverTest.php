<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Publication;

use App\Entity\Image\PublicationCover;
use App\Entity\Publication;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\Publication\PublicationCoverFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Liip\ImagineBundle\Model\Binary;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserPublicationUploadCoverTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_upload_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_upload_cover(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');
        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $response = $this->getResponseAsArray();
        $this->assertNotEmpty($response['uri']);
        $this->assertJsonEquals([
            '@context' => $response['@context'],
            '@id' => $response['@id'],
            '@type' => 'UserPublicationUploadCoverOutput',
            'uri' => $response['uri'],
        ]);
    }

    public function test_upload_cover_not_owner(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create(['username' => 'owner', 'email' => 'owner@test.com']);
        $otherUser = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $owner,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');
        $this->client->loginUser($otherUser);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_upload_cover_not_draft(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_ONLINE,
        ]);

        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');
        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_upload_cover_publication_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $file = new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg');
        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user/publications/999999/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_upload_cover_too_big(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $file = new UploadedFile(__DIR__ . '/fixtures/image-too-big.jpg', 'image-too-big.jpg');
        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/7f87163d-878f-47f5-99ba-a8eb723a1ab2',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'image_file: La largeur de l\'image est trop grande (4100px). La largeur maximale autorisée est de 4000px.',
            'status' => 422,
            'type' => '/validation_errors/7f87163d-878f-47f5-99ba-a8eb723a1ab2',
            'description' => 'image_file: La largeur de l\'image est trop grande (4100px). La largeur maximale autorisée est de 4000px.',
            'violations' => [
                [
                    'propertyPath' => 'image_file',
                    'message' => 'La largeur de l\'image est trop grande (4100px). La largeur maximale autorisée est de 4000px.',
                    'code' => '7f87163d-878f-47f5-99ba-a8eb723a1ab2',
                ],
            ],
        ]);
    }

    public function test_upload_with_no_cover(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], [], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/ad32d13f-c3d4-423b-909a-857b961eb720',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'image_file: Cette valeur ne doit pas être nulle.',
            'status' => 422,
            'type' => '/validation_errors/ad32d13f-c3d4-423b-909a-857b961eb720',
            'description' => 'image_file: Cette valeur ne doit pas être nulle.',
            'violations' => [
                [
                    'propertyPath' => 'image_file',
                    'message' => 'Cette valeur ne doit pas être nulle.',
                    'code' => 'ad32d13f-c3d4-423b-909a-857b961eb720',
                ],
            ],
        ]);
    }

    public function test_upload_cover_rejects_svg(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $file = new UploadedFile(__DIR__ . '/fixtures/image-svg.svg', 'image-svg.svg');
        $this->client->loginUser($user);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => $file], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/744f00bc-4389-4c74-92de-9a43cde55534',
            '@type' => 'ConstraintViolation',
            'title' => 'An error occurred',
            'detail' => 'image_file: Le format de l\'image n\'est pas autorisé. Formats acceptés : JPEG, PNG, GIF, WebP.',
            'status' => 422,
            'type' => '/validation_errors/744f00bc-4389-4c74-92de-9a43cde55534',
            'description' => 'image_file: Le format de l\'image n\'est pas autorisé. Formats acceptés : JPEG, PNG, GIF, WebP.',
            'violations' => [
                [
                    'propertyPath' => 'image_file',
                    'message' => 'Le format de l\'image n\'est pas autorisé. Formats acceptés : JPEG, PNG, GIF, WebP.',
                    'code' => '744f00bc-4389-4c74-92de-9a43cde55534',
                ],
            ],
        ]);
    }

    public function test_a_new_cover_replaces_the_old_one_and_its_resized_copies(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $publication = $this->draftWithCover('replaced-cover.jpg');
        $cacheManager = self::getContainer()->get(CacheManager::class);
        $cacheManager->store(new Binary('resized', 'image/jpeg', 'jpeg'), '/images/publication/cover/replaced-cover.jpg', 'publication_cover_300x300');

        $this->uploadCover($publication);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $cover = $this->onlyCover();
        $this->assertJsonEquals([
            '@context' => [
                '@vocab' => 'http://musicall.test/api/docs.jsonld#',
                'hydra' => 'http://www.w3.org/ns/hydra/core#',
                'uri' => 'UserPublicationUploadCoverOutput/uri',
            ],
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'UserPublicationUploadCoverOutput',
            'uri' => 'http://musicall.test/media/cache/resolve/publication_cover_300x300/images/publication/cover/' . $cover->imageName,
        ]);
        $this->assertSame($cover->id, $cover->publication?->cover?->id);
        $this->assertTrue($storage->fileExists('/images/publication/cover/' . $cover->imageName));
        $this->assertFalse($storage->fileExists('/images/publication/cover/replaced-cover.jpg'));
        $this->assertFalse($cacheManager->isStored('/images/publication/cover/replaced-cover.jpg', 'publication_cover_300x300'));
    }

    public function test_a_cover_the_storage_refuses_leaves_the_old_one(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $publication = $this->draftWithCover('kept-cover.jpg');
        $storage->refusesWrites = true;

        $this->uploadCover($publication);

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
        $this->assertSame($cover->id, $cover->publication?->cover?->id);
        $this->assertTrue($storage->fileExists('/images/publication/cover/kept-cover.jpg'));
    }

    /** The state two overlapping uploads used to leave a publication in. */
    public function test_a_publication_with_a_cover_it_does_not_point_at_takes_another_one(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $publication = $this->draftWithCover('left-behind.jpg');
        // Past the relation's orphanRemoval, which would delete the cover here.
        self::getContainer()->get(EntityManagerInterface::class)->getConnection()->update('publication', ['cover_id' => null], ['id' => $publication->id]);

        $this->uploadCover($publication);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $cover = $this->onlyCover();
        $this->assertJsonEquals([
            '@context' => [
                '@vocab' => 'http://musicall.test/api/docs.jsonld#',
                'hydra' => 'http://www.w3.org/ns/hydra/core#',
                'uri' => 'UserPublicationUploadCoverOutput/uri',
            ],
            '@id' => $this->getResponseAsArray()['@id'],
            '@type' => 'UserPublicationUploadCoverOutput',
            'uri' => 'http://musicall.test/media/cache/resolve/publication_cover_300x300/images/publication/cover/' . $cover->imageName,
        ]);
        $this->assertSame($cover->id, $cover->publication?->cover?->id);
        $this->assertTrue($storage->fileExists('/images/publication/cover/' . $cover->imageName));
        $this->assertFalse($storage->fileExists('/images/publication/cover/left-behind.jpg'));
    }

    public function test_a_removed_cover_leaves_the_storage(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $publication = $this->draftWithCover('removed-cover.jpg');

        $this->client->loginUser($publication->author);
        $this->client->request('DELETE', '/api/user/publications/' . $publication->id . '/cover');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $this->assertSame(0, self::getContainer()->get(EntityManagerInterface::class)->getRepository(PublicationCover::class)->count());
        $this->assertFalse($storage->fileExists('/images/publication/cover/removed-cover.jpg'));
    }

    private function draftWithCover(string $imageName): Publication
    {
        $publication = PublicationFactory::new()->create([
            'author' => UserFactory::new()->asBaseUser()->create(),
            'subCategory' => PublicationSubCategoryFactory::new()->asNews()->create(),
            'status' => Publication::STATUS_DRAFT,
        ]);
        $publication->cover = PublicationCoverFactory::new()->create(['publication' => $publication, 'imageName' => $imageName]);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        self::getContainer()->get('oneup_flysystem.musicall_filesystem')->write('/images/publication/cover/' . $imageName, 'stored');

        return $publication;
    }

    private function uploadCover(Publication $publication): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->client->loginUser($publication->author);
        $this->client->request('POST', '/api/user/publications/' . $publication->id . '/upload-cover', [], ['imageFile' => new UploadedFile(__DIR__ . '/fixtures/image-ok.jpeg', 'image-ok.jpeg')], [
            'CONTENT_TYPE' => 'multipart/form-data',
        ]);
    }

    /** Read afresh, through a new manager when the request has closed its own. */
    private function onlyCover(): PublicationCover
    {
        $entityManager = self::getContainer()->get('doctrine')->resetManager();
        $covers = $entityManager->getRepository(PublicationCover::class)->findAll();
        $this->assertCount(1, $covers);

        return $covers[0];
    }
}
