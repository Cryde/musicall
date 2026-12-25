<?php

namespace App\Tests\Api\Publication;

use App\Entity\Gallery;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\GalleryFactory;
use App\Tests\Factory\Publication\GalleryImageFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;



#[ResetDatabase]
class GalleryGetTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_item_gallery(): void
    {
        $author = UserFactory::new()->asAdminUser()->create();
        $gallery = GalleryFactory::new([
            'author'              => $author,
            'creationDatetime'    => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2020-01-02T02:03:04+00:00'),
            'updateDatetime'     => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2021-01-02T02:03:04+00:00'),
            'publicationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2022-01-02T02:03:04+00:00'),
            'description'    => 'Petite description de la gallery',
            'slug'                => 'titre-de-la-gallery',
            'status'              => Gallery::STATUS_ONLINE,
            'title'               => 'Titre de la gallery',
        ])->create();
        $cover = GalleryImageFactory::new(['imageName' => 'cover.jpg', 'gallery' => $gallery])->create();
        GalleryImageFactory::new(['imageName' => 'image2.jpg', 'gallery' => $gallery])->create();
        $gallery->coverImage = $cover;
        \Zenstruck\Foundry\Persistence\save($gallery);

        $this->client->request('GET', '/api/galleries/titre-de-la-gallery');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Gallery',
            '@id' => '/api/galleries/titre-de-la-gallery',
            '@type' => 'Gallery',
            'title' => 'Titre de la gallery',
            'author' => [
                '@type' => 'Author',
                'username' => 'user_admin',
                'display_name' => 'user_admin',
            ],
            'slug' => 'titre-de-la-gallery',
            'publication_datetime' => '2022-01-02T02:03:04+00:00',
            'category' => [
                '@type' => 'Category',
                'id' => 0,
                'title' => 'gallery',
                'slug' => 'gallery',
                'is_course' => false,
            ],
            'description' => 'Petite description de la gallery',
            'cover' => [
                '@type' => 'Cover',
                'cover_url' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_medium/images/gallery/' . $gallery->id . '/cover.jpg',
            ],
            'images' => [
                [
                    '@type' => 'GalleryImage',
                    'sizes' => [
                        'small' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_small/images/gallery/' . $gallery->id . '/cover.jpg',
                        'medium' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_medium/images/gallery/' . $gallery->id . '/cover.jpg',
                        'full' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_full/images/gallery/' . $gallery->id . '/cover.jpg',
                    ],
                ],
                [
                    '@type' => 'GalleryImage',
                    'sizes' => [
                        'small' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_small/images/gallery/' . $gallery->id . '/image2.jpg',
                        'medium' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_medium/images/gallery/' . $gallery->id . '/image2.jpg',
                        'full' => 'http://musicall.test/media/cache/resolve/gallery_image_filter_full/images/gallery/' . $gallery->id . '/image2.jpg',
                    ],
                ],
            ],
        ]);
    }

    public function test_get_item_publication_not_found(): void
    {
        $this->client->request('GET', '/api/galleries/not_found');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title'       => 'An error occurred',
            'description' => 'Gallery inexistante',
            'detail'            => 'Gallery inexistante',
            'status'            => 404,
            'type'              => '/errors/404',
            '@context' => '/api/contexts/Error',
        ]);
    }

    #[DataProvider('notOnline')]
    public function test_a_gallery_that_is_not_online_is_not_found_by_its_slug_even_for_its_author(int $status): void
    {
        $author = UserFactory::new()->asBaseUser()->create();
        GalleryFactory::createOne(['author' => $author, 'slug' => 'ma-galerie', 'status' => $status, 'publicationDatetime' => null]);

        $this->client->loginUser($author);
        $this->client->request('GET', '/api/galleries/ma-galerie');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Gallery inexistante',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Gallery inexistante',
        ]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function notOnline(): iterable
    {
        yield 'draft' => [Gallery::STATUS_DRAFT];
        yield 'pending' => [Gallery::STATUS_PENDING];
    }
}
