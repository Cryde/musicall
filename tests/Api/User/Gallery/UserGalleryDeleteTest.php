<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Gallery;

use App\Entity\Gallery;
use App\Entity\Image\GalleryImage;
use App\Repository\GalleryRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\GalleryFactory;
use App\Tests\Factory\Publication\GalleryImageFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserGalleryDeleteTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_delete_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);

        $this->client->request('DELETE', '/api/user/galleries/' . $gallery->id);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_delete_success(): void
    {
        $galleryRepository = self::getContainer()->get(GalleryRepository::class);
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_DRAFT,
        ]);
        $galleryId = $gallery->id;

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/galleries/' . $galleryId);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $deletedGallery = $galleryRepository->find($galleryId);
        $this->assertNull($deletedGallery);
    }

    public function test_delete_not_owner(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create(['username' => 'owner', 'email' => 'owner@test.com']);
        $otherUser = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $gallery = GalleryFactory::new()->create([
            'author' => $owner,
            'status' => Gallery::STATUS_DRAFT,
        ]);

        $this->client->loginUser($otherUser);
        $this->client->request('DELETE', '/api/user/galleries/' . $gallery->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu n\'es pas autorisé à supprimer cette galerie',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu n\'es pas autorisé à supprimer cette galerie',
        ]);
    }

    public function test_delete_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/galleries/999999');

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

    public function test_delete_online_gallery(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create([
            'author' => $user,
            'status' => Gallery::STATUS_ONLINE,
        ]);

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/galleries/' . $gallery->id);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu ne peux pas supprimer une galerie publiée',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu ne peux pas supprimer une galerie publiée',
        ]);
    }

    /**
     * @param list<string> $imageNames
     */
    #[DataProvider('galleryPictures')]
    public function test_a_draft_goes_with_its_pictures(array $imageNames, ?string $coverName): void
    {
        $this->client->disableReboot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create(['author' => $user, 'status' => Gallery::STATUS_DRAFT]);
        $galleryId = $gallery->id;
        foreach ($imageNames as $imageName) {
            $image = GalleryImageFactory::new()->create(['gallery' => $gallery, 'imageName' => $imageName]);
            if ($imageName === $coverName) {
                $gallery->coverImage = $image;
            }
            $filesystem->write('/images/gallery/' . $galleryId . '/' . $imageName, 'stored');
        }
        $entityManager->flush();
        $entityManager->clear();

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/galleries/' . $galleryId);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame('', $this->client->getResponse()->getContent());
        $entityManager->clear();
        $this->assertSame(0, $entityManager->getRepository(Gallery::class)->count());
        $this->assertSame(0, $entityManager->getRepository(GalleryImage::class)->count());
        $this->assertSame([], $filesystem->listContents('/', true)->toArray());
    }

    public function test_a_deletion_that_fails_leaves_the_draft_its_cover(): void
    {
        $this->client->disableReboot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $user = UserFactory::new()->asBaseUser()->create();
        $gallery = GalleryFactory::new()->create(['author' => $user, 'status' => Gallery::STATUS_DRAFT]);
        $gallery->coverImage = GalleryImageFactory::new()->create(['gallery' => $gallery, 'imageName' => 'cover.jpg']);
        $coverId = $gallery->coverImage->id;
        $coverPath = '/images/gallery/' . $gallery->id . '/cover.jpg';
        $filesystem->write($coverPath, 'stored');
        $entityManager->flush();
        $entityManager->getEventManager()->addEventListener(Events::onFlush, new class {
            public function onFlush(OnFlushEventArgs $event): void
            {
                if ($event->getObjectManager()->getUnitOfWork()->getScheduledEntityDeletions() !== []) {
                    throw new \RuntimeException('the database refuses');
                }
            }
        });

        $this->client->loginUser($user);
        $this->client->request('DELETE', '/api/user/galleries/' . $gallery->id, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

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
        $this->assertSame([$coverId], self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT cover_image_id FROM gallery'));
        $this->assertTrue($filesystem->fileExists($coverPath));
    }

    /**
     * @return iterable<string, array{list<string>, ?string}>
     */
    public static function galleryPictures(): iterable
    {
        yield 'a cover' => [['cover.jpg'], 'cover.jpg'];
        yield 'images' => [['first.jpg', 'second.jpg'], null];
        yield 'a cover and images' => [['cover.jpg', 'first.jpg', 'second.jpg'], 'cover.jpg'];
    }
}
