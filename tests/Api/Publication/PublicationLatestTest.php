<?php

declare(strict_types=1);

namespace App\Tests\Api\Publication;

use App\Entity\Publication;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Metric\VoteCacheFactory;
use App\Tests\Factory\Metric\VoteFactory;
use App\Tests\Factory\Metric\ViewCacheFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class PublicationLatestTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_get_latest_publications_default_limit(): void
    {
        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $author = UserFactory::new()->asAdminUser()->create();

        $newest = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-03-01T00:00:00+00:00'),
            'shortDescription'    => 'Newest',
            'slug'                => 'newest',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Newest',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $middle = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-02-01T00:00:00+00:00'),
            'shortDescription'    => 'Middle',
            'slug'                => 'middle',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Middle',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $oldest = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-01-01T00:00:00+00:00'),
            'shortDescription'    => 'Oldest',
            'slug'                => 'oldest',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Oldest',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        // Draft must NOT appear
        PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2026-01-01T00:00:00+00:00'),
            'shortDescription'    => 'Draft',
            'slug'                => 'draft',
            'status'              => Publication::STATUS_DRAFT,
            'subCategory'         => $sub,
            'title'               => 'Draft',
            'type'                => Publication::TYPE_TEXT,
        ])->create();

        $this->client->request('GET', '/api/publications/latest');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/publications/latest',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'                  => '/api/publications/newest',
                    '@type'                => 'Publication',
                    'id'                   => $newest->id,
                    'title'                => 'Newest',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $sub->id,
                        'title'      => 'Chroniques',
                        'slug'       => 'chroniques',
                        'is_course'  => false,
                    ],
                    'author'               => [
                        '@type'    => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'newest',
                    'publication_datetime' => '2025-03-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Newest',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
                [
                    '@id'                  => '/api/publications/middle',
                    '@type'                => 'Publication',
                    'id'                   => $middle->id,
                    'title'                => 'Middle',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $sub->id,
                        'title'      => 'Chroniques',
                        'slug'       => 'chroniques',
                        'is_course'  => false,
                    ],
                    'author'               => [
                        '@type'    => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'middle',
                    'publication_datetime' => '2025-02-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Middle',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
                [
                    '@id'                  => '/api/publications/oldest',
                    '@type'                => 'Publication',
                    'id'                   => $oldest->id,
                    'title'                => 'Oldest',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $sub->id,
                        'title'      => 'Chroniques',
                        'slug'       => 'chroniques',
                        'is_course'  => false,
                    ],
                    'author'               => [
                        '@type'    => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'oldest',
                    'publication_datetime' => '2025-01-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Oldest',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
            ],
            'totalItems' => 3,
        ]);
    }

    public function test_get_latest_publications_with_exclude_id_and_limit(): void
    {
        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $author = UserFactory::new()->asAdminUser()->create();

        $newest = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-03-01T00:00:00+00:00'),
            'shortDescription'    => 'Newest',
            'slug'                => 'newest',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Newest',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $middle = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-02-01T00:00:00+00:00'),
            'shortDescription'    => 'Middle',
            'slug'                => 'middle',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Middle',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-01-01T00:00:00+00:00'),
            'shortDescription'    => 'Oldest',
            'slug'                => 'oldest',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Oldest',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $this->client->request('GET', sprintf('/api/publications/latest?excludeId=%d&count=1', $newest->id));
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/publications/latest',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'                  => '/api/publications/middle',
                    '@type'                => 'Publication',
                    'id'                   => $middle->id,
                    'title'                => 'Middle',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $sub->id,
                        'title'      => 'Chroniques',
                        'slug'       => 'chroniques',
                        'is_course'  => false,
                    ],
                    'author'               => [
                        '@type'    => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'middle',
                    'publication_datetime' => '2025-02-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Middle',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
            ],
            'totalItems' => 1,
            'view'       => [
                '@id'   => sprintf('/api/publications/latest?count=1&excludeId=%d', $newest->id),
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_get_latest_publications_filtered_by_sub_category_type(): void
    {
        $publicationCategory = PublicationSubCategoryFactory::new()->asChronique()->create();
        $courseCategory = PublicationSubCategoryFactory::new()->asCourse()->create();
        $author = UserFactory::new()->asAdminUser()->create();

        PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-03-01T00:00:00+00:00'),
            'shortDescription'    => 'Publi',
            'slug'                => 'publi-1',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $publicationCategory,
            'title'               => 'Publi 1',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $course = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-02-01T00:00:00+00:00'),
            'shortDescription'    => 'Cours',
            'slug'                => 'cours-1',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $courseCategory,
            'title'               => 'Cours 1',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $this->client->request('GET', '/api/publications/latest?subCategoryType=2&count=5');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/publications/latest',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'                  => '/api/publications/cours-1',
                    '@type'                => 'Publication',
                    'id'                   => $course->id,
                    'title'                => 'Cours 1',
                    'sub_category'         => [
                        '@type'      => 'SubCategory',
                        'id'         => $courseCategory->id,
                        'title'      => 'Cours',
                        'slug'       => 'cours',
                        'is_course'  => true,
                    ],
                    'author'               => [
                        '@type'    => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug'                 => 'cours-1',
                    'publication_datetime' => '2025-02-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Cours',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
            ],
            'totalItems' => 1,
            'view'       => [
                '@id'   => '/api/publications/latest?count=5&subCategoryType=2',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    public function test_get_latest_publications_batches_user_votes(): void
    {
        // Regression guard for the DTO migration: vote resolution must be batched per
        // request and map correctly to the right item in a multi-row response.
        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $author = UserFactory::new()->asAdminUser()->create();
        $currentUser = UserFactory::new()->asBaseUser()->create();

        $votedCache = VoteCacheFactory::new(['upvoteCount' => 1, 'downvoteCount' => 0])->create();
        VoteFactory::new([
            'voteCache' => $votedCache,
            'user' => $currentUser,
            'value' => 1,
            'entityType' => 'app_publication',
            'identifier' => 'test',
        ])->create();

        $voted = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-03-01T00:00:00+00:00'),
            'shortDescription'    => 'Voted',
            'slug'                => 'voted',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Voted',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
            'voteCache'           => $votedCache,
        ])->create();
        $other = PublicationFactory::new([
            'author'              => $author,
            'publicationDatetime' => \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, '2025-02-01T00:00:00+00:00'),
            'shortDescription'    => 'Other',
            'slug'                => 'other',
            'status'              => Publication::STATUS_ONLINE,
            'subCategory'         => $sub,
            'title'               => 'Other',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => ViewCacheFactory::new(['count' => 0])->create(),
        ])->create();

        $this->client->loginUser($currentUser);
        $this->client->request('GET', '/api/publications/latest');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/publications/latest',
            '@type'      => 'Collection',
            'member'     => [
                [
                    '@id'                  => '/api/publications/voted',
                    '@type'                => 'Publication',
                    'id'                   => $voted->id,
                    'title'                => 'Voted',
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
                    'slug'                 => 'voted',
                    'publication_datetime' => '2025-03-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Voted',
                    'language'             => 'fr',
                    'upvotes'              => 1,
                    'downvotes'            => 0,
                    'user_vote'            => 1,
                ],
                [
                    '@id'                  => '/api/publications/other',
                    '@type'                => 'Publication',
                    'id'                   => $other->id,
                    'title'                => 'Other',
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
                    'slug'                 => 'other',
                    'publication_datetime' => '2025-02-01T00:00:00+00:00',
                    'cover'                => null,
                    'description'          => 'Other',
                    'language'             => 'fr',
                    'upvotes'              => 0,
                    'downvotes'            => 0,
                    'user_vote'            => null,
                ],
            ],
            'totalItems' => 2,
        ]);
    }

    public function test_get_latest_publications_empty(): void
    {
        $this->client->request('GET', '/api/publications/latest');
        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context'   => '/api/contexts/Publication',
            '@id'        => '/api/publications/latest',
            '@type'      => 'Collection',
            'member'     => [],
            'totalItems' => 0,
        ]);
    }

    public function test_get_latest_publications_rejects_count_out_of_range(): void
    {
        $this->client->request('GET', '/api/publications/latest?count=0');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id'      => '/api/validation_errors/04b91c99-a946-4221-afc5-e65ebac401eb',
            '@type'    => 'ConstraintViolation',
            'status'   => 422,
            'violations' => [
                [
                    'propertyPath' => 'count',
                    'message'      => 'Cette valeur doit être comprise entre 1 et 20.',
                    'code'         => '04b91c99-a946-4221-afc5-e65ebac401eb',
                ],
            ],
            'detail'      => 'count: Cette valeur doit être comprise entre 1 et 20.',
            'description' => 'count: Cette valeur doit être comprise entre 1 et 20.',
            'type'        => '/validation_errors/04b91c99-a946-4221-afc5-e65ebac401eb',
            'title'       => 'An error occurred',
        ]);
    }

    public function test_get_latest_publications_rejects_negative_exclude_id(): void
    {
        $this->client->request('GET', '/api/publications/latest?excludeId=-1');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id'      => '/api/validation_errors/778b7ae0-84d3-481a-9dec-35fdb64b1d78',
            '@type'    => 'ConstraintViolation',
            'status'   => 422,
            'violations' => [
                [
                    'propertyPath' => 'exclude_id',
                    'message'      => 'Cette valeur doit être strictement positive.',
                    'code'         => '778b7ae0-84d3-481a-9dec-35fdb64b1d78',
                ],
            ],
            'detail'      => 'exclude_id: Cette valeur doit être strictement positive.',
            'description' => 'exclude_id: Cette valeur doit être strictement positive.',
            'type'        => '/validation_errors/778b7ae0-84d3-481a-9dec-35fdb64b1d78',
            'title'       => 'An error occurred',
        ]);
    }

    public function test_get_latest_publications_rejects_invalid_sub_category_type(): void
    {
        $this->client->request('GET', '/api/publications/latest?subCategoryType=3');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id'      => '/api/validation_errors/04b91c99-a946-4221-afc5-e65ebac401eb',
            '@type'    => 'ConstraintViolation',
            'status'   => 422,
            'violations' => [
                [
                    'propertyPath' => 'sub_category_type',
                    'message'      => 'Cette valeur doit être comprise entre 1 et 2.',
                    'code'         => '04b91c99-a946-4221-afc5-e65ebac401eb',
                ],
            ],
            'detail'      => 'sub_category_type: Cette valeur doit être comprise entre 1 et 2.',
            'description' => 'sub_category_type: Cette valeur doit être comprise entre 1 et 2.',
            'type'        => '/validation_errors/04b91c99-a946-4221-afc5-e65ebac401eb',
            'title'       => 'An error occurred',
        ]);
    }

    public function test_get_latest_publications_in_english(): void
    {
        $news = PublicationSubCategoryFactory::new()->asNews()->create();
        $author = UserFactory::new()->asAdminUser()->create();
        // The newest, so leaving it out is the filter's doing, not the limit's.
        PublicationFactory::new([
            'author' => $author, 'subCategory' => $news, 'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_TEXT, 'language' => 'fr', 'slug' => 'un-article',
            'publicationDatetime' => new \DateTimeImmutable('2022-01-03 10:00:00'),
        ])->create();
        $english = PublicationFactory::new([
            'author' => $author, 'subCategory' => $news, 'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_TEXT, 'language' => 'en', 'title' => 'An article', 'slug' => 'an-article',
            'shortDescription' => 'In English', 'publicationDatetime' => new \DateTimeImmutable('2022-01-02 10:00:00'),
        ])->create();
        $video = PublicationFactory::new([
            'author' => $author, 'subCategory' => $news, 'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_VIDEO, 'title' => 'Une video', 'slug' => 'v-une-video',
            'publicationDatetime' => new \DateTimeImmutable('2022-01-01 10:00:00'),
        ])->create();

        $this->client->request('GET', '/api/publications/latest', ['count' => 3], [], ['HTTP_X_LOCALE' => 'en']);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Publication',
            '@id' => '/api/publications/latest',
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/publications/an-article',
                    '@type' => 'Publication',
                    'id' => $english->id,
                    'title' => 'An article',
                    'sub_category' => [
                        '@type' => 'SubCategory',
                        'id' => $news->id,
                        'title' => 'News',
                        'slug' => 'news',
                        'is_course' => false,
                    ],
                    'author' => [
                        '@type' => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug' => 'an-article',
                    'publication_datetime' => '2022-01-02T10:00:00+00:00',
                    'cover' => null,
                    'description' => 'In English',
                    'language' => 'en',
                    'upvotes' => 0,
                    'downvotes' => 0,
                    'user_vote' => null,
                ],
                [
                    '@id' => '/api/publications/v-une-video',
                    '@type' => 'Publication',
                    'id' => $video->id,
                    'title' => 'Une video',
                    'sub_category' => [
                        '@type' => 'SubCategory',
                        'id' => $news->id,
                        'title' => 'News',
                        'slug' => 'news',
                        'is_course' => false,
                    ],
                    'author' => [
                        '@type' => 'Author',
                        'username' => 'user_admin',
                        'display_name' => 'user_admin',
                        'deletion_datetime' => null,
                    ],
                    'slug' => 'v-une-video',
                    'publication_datetime' => '2022-01-01T10:00:00+00:00',
                    'cover' => null,
                    'description' => null,
                    'language' => null,
                    'upvotes' => 0,
                    'downvotes' => 0,
                    'user_vote' => null,
                ],
            ],
            'totalItems' => 2,
            'view' => [
                '@id' => '/api/publications/latest?count=3',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }
}
