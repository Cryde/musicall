<?php

declare(strict_types=1);

namespace App\Tests\Api\Admin\Publication;

use App\Entity\Publication;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Metric\ViewCacheFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class PublicationPendingListTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_pending_publications_as_admin(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        PublicationFactory::new([
            'author'      => $admin,
            'status'      => Publication::STATUS_DRAFT,
            'subCategory' => $sub,
        ])->create();
        PublicationFactory::new([
            'author'      => $admin,
            'status'      => Publication::STATUS_ONLINE,
            'subCategory' => $sub,
        ])->create();

        $viewCache = ViewCacheFactory::new(['count' => 123])->create();
        $publication = PublicationFactory::new([
            'author'              => $admin,
            'content'             => 'publication_content',
            'creationDatetime'    => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2020-01-02T02:03:04+00:00'),
            'editionDatetime'     => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2021-01-02T02:03:04+00:00'),
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2022-01-02T02:03:04+00:00'),
            'shortDescription'    => 'Petite description de la publication',
            'slug'                => 'titre-de-la-publication',
            'status'              => Publication::STATUS_PENDING,
            'subCategory'         => $sub,
            'title'               => 'Titre de la publication',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => $viewCache,
        ])->create();

        $this->client->loginUser($admin);
        $this->client->enableProfiler();
        self::getContainer()->get('doctrine')->getManager()->clear();
        self::getContainer()->get('doctrine.debug_data_holder')->reset();
        $this->client->request('GET', '/api/admin/publications/pending');
        $this->assertResponseIsSuccessful();
        $this->assertNoQueryReadsTable('user_profile', 'An author profile must come with the queue, never in a query of its own');
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/admin/publications/pending',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'                  => '/api/publications/' . $publication->slug,
                    '@type'                => 'Publication',
                    'id'                   => $publication->id,
                    'title'                => 'Titre de la publication',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $sub->id,
                        'title'      => 'Chroniques',
                        'slug'       => 'chroniques',
                        'is_course'  => false,
                    ],
                    'author'               => [
                        '@type'             => 'Author',
                        'username'          => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'titre-de-la-publication',
                    'publication_datetime' => '2022-01-02T02:03:04+00:00',
                    'cover'                => null,
                    'description'          => 'Petite description de la publication',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_the_queue_lists_every_language(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $sub = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new([
            'author'              => $admin,
            'publicationDatetime' => new \DateTimeImmutable('2022-01-02 10:00:00'),
            'shortDescription'    => 'In English',
            'slug'                => 'an-article',
            'status'              => Publication::STATUS_PENDING,
            'subCategory'         => $sub,
            'title'               => 'An article',
            'type'                => Publication::TYPE_TEXT,
            'language'            => 'en',
        ])->create();

        $this->client->loginUser($admin);
        // A French page, whose public listings leave English out.
        $this->client->request('GET', '/api/admin/publications/pending', [], [], ['HTTP_X_LOCALE' => 'fr']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/admin/publications/pending',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'                  => '/api/publications/an-article',
                    '@type'                => 'Publication',
                    'id'                   => $publication->id,
                    'title'                => 'An article',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $sub->id,
                        'title'      => 'News',
                        'slug'       => 'news',
                        'is_course'  => false,
                    ],
                    'author'               => [
                        '@type'             => 'Author',
                        'username'          => 'user_admin',
                        'display_name'      => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'an-article',
                    'publication_datetime' => '2022-01-02T10:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'In English',
                    'language'             => 'en',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
            ],
            'totalItems' => 1,
        ]);
    }

    public function test_get_pending_publications_not_logged(): void
    {
        $this->client->request('GET', '/api/admin/publications/pending');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code'    => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_get_pending_publications_as_normal_user(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/admin/publications/pending');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
