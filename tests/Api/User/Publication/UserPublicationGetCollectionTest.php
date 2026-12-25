<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Publication;

use App\Entity\Publication;
use App\Entity\PublicationSubCategory;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserPublicationGetCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $this->client->request('GET', '/api/user/publications');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            'code' => 401,
            'message' => 'JWT Token not found',
        ]);
    }

    public function test_get_collection(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $publication1 = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Publication 1',
            'slug' => 'publication-1',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-01T10:00:00+00:00'),
            'editionDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-02T10:00:00+00:00'),
        ]);

        $publication2 = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Publication 2',
            'slug' => 'publication-2',
            'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_TEXT,
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-02T10:00:00+00:00'),
            'editionDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-03T10:00:00+00:00'),
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?sortBy=creation_datetime&sortOrder=desc');
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame('/api/contexts/UserPublication', $response['@context']);
        $this->assertSame('/api/user/publications', $response['@id']);
        $this->assertSame('Collection', $response['@type']);
        $this->assertSame(2, $response['totalItems']);
        $this->assertCount(2, $response['member']);
        $this->assertSame($publication2->id, $response['member'][0]['id']);
        $this->assertSame('Publication 2', $response['member'][0]['title']);
        $this->assertSame(Publication::STATUS_ONLINE, $response['member'][0]['status_id']);
        $this->assertSame($publication1->id, $response['member'][1]['id']);
        $this->assertSame('Publication 1', $response['member'][1]['title']);
        $this->assertSame(Publication::STATUS_DRAFT, $response['member'][1]['status_id']);
    }

    public function test_get_collection_names_each_language_and_its_translations(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $original = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Mon article',
            'slug' => 'mon-article',
            'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_TEXT,
            'language' => 'fr',
            'creationDatetime' => new \DateTime('2024-01-01 10:00:00'),
            'editionDatetime' => new \DateTime('2024-01-02 10:00:00'),
        ]);
        $translation = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'My article',
            'slug' => 'my-article-',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
            'language' => 'en',
            'creationDatetime' => new \DateTime('2024-01-03 10:00:00'),
            'editionDatetime' => new \DateTime('2024-01-04 10:00:00'),
        ]);
        $translation->joinTranslationGroupOf($original);
        $video = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Ma video',
            'slug' => 'v-ma-video',
            'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_VIDEO,
            'creationDatetime' => new \DateTime('2024-01-05 10:00:00'),
            'editionDatetime' => new \DateTime('2024-01-06 10:00:00'),
        ]);
        self::getContainer()->get('doctrine')->getManager()->flush();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?sortBy=creation_datetime&sortOrder=asc');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserPublication',
            '@id' => '/api/user/publications',
            '@type' => 'Collection',
            'member' => [
                [
                    '@id' => '/api/user_publications/' . $original->id,
                    '@type' => 'UserPublication',
                    'id' => $original->id,
                    'title' => 'Mon article',
                    'slug' => 'mon-article',
                    'creation_datetime' => '2024-01-01T10:00:00+00:00',
                    'edition_datetime' => '2024-01-02T10:00:00+00:00',
                    'status_id' => Publication::STATUS_ONLINE,
                    'type_id' => Publication::TYPE_TEXT,
                    'language' => 'fr',
                    'translation_languages' => ['en'],
                    'category' => [
                        '@type' => 'UserPublicationCategory',
                        'id' => $category->id,
                        'title' => 'News',
                        'slug' => 'news',
                    ],
                ],
                [
                    '@id' => '/api/user_publications/' . $translation->id,
                    '@type' => 'UserPublication',
                    'id' => $translation->id,
                    'title' => 'My article',
                    'slug' => 'my-article-',
                    'creation_datetime' => '2024-01-03T10:00:00+00:00',
                    'edition_datetime' => '2024-01-04T10:00:00+00:00',
                    'status_id' => Publication::STATUS_DRAFT,
                    'type_id' => Publication::TYPE_TEXT,
                    'language' => 'en',
                    'translation_languages' => ['fr'],
                    'category' => [
                        '@type' => 'UserPublicationCategory',
                        'id' => $category->id,
                        'title' => 'News',
                        'slug' => 'news',
                    ],
                ],
                [
                    '@id' => '/api/user_publications/' . $video->id,
                    '@type' => 'UserPublication',
                    'id' => $video->id,
                    'title' => 'Ma video',
                    'slug' => 'v-ma-video',
                    'creation_datetime' => '2024-01-05T10:00:00+00:00',
                    'edition_datetime' => '2024-01-06T10:00:00+00:00',
                    'status_id' => Publication::STATUS_ONLINE,
                    'type_id' => Publication::TYPE_VIDEO,
                    'translation_languages' => [],
                    'category' => [
                        '@type' => 'UserPublicationCategory',
                        'id' => $category->id,
                        'title' => 'News',
                        'slug' => 'news',
                    ],
                ],
            ],
            'totalItems' => 3,
            'view' => [
                '@id' => '/api/user/publications?sortBy=creation_datetime&sortOrder=asc',
                '@type' => 'PartialCollectionView',
            ],
            'search' => [
                '@type' => 'IriTemplate',
                'template' => '/api/user/publications{?category}',
                'variableRepresentation' => 'BasicRepresentation',
                'mapping' => [
                    [
                        '@type' => 'IriTemplateMapping',
                        'variable' => 'category',
                        'property' => 'category',
                        'required' => false,
                    ],
                ],
            ],
        ]);
    }

    public function test_get_collection_only_own_publications(): void
    {
        $user1 = UserFactory::new()->asBaseUser()->create(['username' => 'user1', 'email' => 'user1@test.com']);
        $user2 = UserFactory::new()->asBaseUser()->create(['username' => 'user2', 'email' => 'user2@test.com']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $user1Publication = PublicationFactory::new()->create([
            'author' => $user1,
            'subCategory' => $category,
            'title' => 'User 1 Publication',
            'slug' => 'user-1-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-01T10:00:00+00:00'),
        ]);

        PublicationFactory::new()->create([
            'author' => $user2,
            'subCategory' => $category,
            'title' => 'User 2 Publication',
            'slug' => 'user-2-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user1);
        $this->client->request('GET', '/api/user/publications');
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(1, $response['totalItems']);
        $this->assertCount(1, $response['member']);
        $this->assertSame($user1Publication->id, $response['member'][0]['id']);
        $this->assertSame('User 1 Publication', $response['member'][0]['title']);
    }

    public function test_get_collection_excludes_courses(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $publicationCategory = PublicationSubCategoryFactory::new()->asNews()->create();
        $courseCategory = PublicationSubCategoryFactory::new()->create([
            'title' => 'Course Category',
            'slug' => 'course-category',
            'type' => PublicationSubCategory::TYPE_COURSE,
        ]);

        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $publicationCategory,
            'title' => 'Publication',
            'slug' => 'publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $courseCategory,
            'title' => 'Course',
            'slug' => 'course',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications');
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(1, $response['totalItems']);
        $this->assertCount(1, $response['member']);
        $this->assertSame($publication->id, $response['member'][0]['id']);
        $this->assertSame('Publication', $response['member'][0]['title']);
    }

    public function test_get_collection_filter_by_status(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $draftPublication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Draft Publication',
            'slug' => 'draft-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Online Publication',
            'slug' => 'online-publication',
            'status' => Publication::STATUS_ONLINE,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?status=' . Publication::STATUS_DRAFT);
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(1, $response['totalItems']);
        $this->assertCount(1, $response['member']);
        $this->assertSame($draftPublication->id, $response['member'][0]['id']);
        $this->assertSame('Draft Publication', $response['member'][0]['title']);
    }

    public function test_get_collection_filter_by_category(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $newsCategory = PublicationSubCategoryFactory::new()->asNews()->create();
        $articleCategory = PublicationSubCategoryFactory::new()->asArticle()->create();

        $newsPublication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $newsCategory,
            'title' => 'News Publication',
            'slug' => 'news-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $articleCategory,
            'title' => 'Article Publication',
            'slug' => 'article-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?category=' . $newsCategory->id);
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(1, $response['totalItems']);
        $this->assertCount(1, $response['member']);
        $this->assertSame($newsPublication->id, $response['member'][0]['id']);
        $this->assertSame('News Publication', $response['member'][0]['title']);
    }

    public function test_get_collection_pagination_first_page(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        for ($i = 1; $i <= 15; $i++) {
            PublicationFactory::new()->create([
                'author' => $user,
                'subCategory' => $category,
                'title' => 'Publication ' . $i,
                'slug' => 'publication-' . $i,
                'status' => Publication::STATUS_DRAFT,
                'type' => Publication::TYPE_TEXT,
            ]);
        }

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?itemsPerPage=10');
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(15, $response['totalItems']);
        $this->assertCount(10, $response['member']);
    }

    public function test_get_collection_pagination_second_page(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        for ($i = 1; $i <= 15; $i++) {
            PublicationFactory::new()->create([
                'author' => $user,
                'subCategory' => $category,
                'title' => 'Publication ' . $i,
                'slug' => 'publication-' . $i,
                'status' => Publication::STATUS_DRAFT,
                'type' => Publication::TYPE_TEXT,
            ]);
        }

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?itemsPerPage=10&page=2');
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(15, $response['totalItems']);
        $this->assertCount(5, $response['member']);
    }

    public function test_get_collection_sort_by_title(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $zebraPublication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Zebra Publication',
            'slug' => 'zebra-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-01T10:00:00+00:00'),
        ]);

        $alphaPublication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Alpha Publication',
            'slug' => 'alpha-publication',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
            'creationDatetime' => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2024-01-02T10:00:00+00:00'),
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications?sortBy=title&sortOrder=asc');
        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(2, $response['totalItems']);
        $this->assertCount(2, $response['member']);
        $this->assertSame($alphaPublication->id, $response['member'][0]['id']);
        $this->assertSame('Alpha Publication', $response['member'][0]['title']);
        $this->assertSame($zebraPublication->id, $response['member'][1]['id']);
        $this->assertSame('Zebra Publication', $response['member'][1]['title']);
    }

    public function test_get_collection_refuses_a_page_size_below_zero(): void
    {
        $this->client->loginUser(UserFactory::new()->asBaseUser()->create());
        $this->client->request('GET', '/api/user/publications?itemsPerPage=-1');

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/400',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Limit should not be less than 0',
            'status' => 400,
            'type' => '/errors/400',
            'description' => 'Limit should not be less than 0',
        ]);
    }
}
