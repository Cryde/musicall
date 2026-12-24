<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Publication;

use App\Entity\Publication;
use App\Repository\PublicationRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\Length;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserPublicationCreateTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_not_logged(): void
    {
        $this->client->request('POST', '/api/user/publications', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_create_publication(): void
    {
        $publicationRepository = self::getContainer()->get(PublicationRepository::class);
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => 'My New Publication',
            'categoryId' => $category->id,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $publications = $publicationRepository->findBy(['author' => $user]);
        $this->assertCount(1, $publications);

        $createdPublication = $publications[0];
        $this->assertEquals('My New Publication', $createdPublication->title);
        $this->assertEquals(Publication::STATUS_DRAFT, $createdPublication->status);
        $this->assertEquals(Publication::TYPE_TEXT, $createdPublication->type);
        $this->assertSame('fr', $createdPublication->language);
        $this->assertEquals($category->id, $createdPublication->subCategory->id);

        $response = $this->getResponseAsArray();
        $this->assertSame('UserPublicationEdit', $response['@type']);
        $this->assertSame('My New Publication', $response['title']);
        $this->assertSame(Publication::STATUS_DRAFT, $response['status_id']);
        $this->assertSame($category->id, $response['category']['id']);
        $this->assertSame('News', $response['category']['title']);
        $this->assertSame('fr', $response['language']);
    }

    public function test_create_publication_takes_the_author_locale(): void
    {
        $publicationRepository = self::getContainer()->get(PublicationRepository::class);
        $user = UserFactory::new()->asBaseUser()->create(['locale' => 'en']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => 'My New Publication',
            'categoryId' => $category->id,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $publications = $publicationRepository->findBy(['author' => $user]);
        $this->assertCount(1, $publications);
        $this->assertSame('en', $publications[0]->language);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserPublicationEdit',
            '@id' => '/api/user/publications/' . $publications[0]->id . '/edit',
            '@type' => 'UserPublicationEdit',
            'id' => $publications[0]->id,
            'title' => 'My New Publication',
            'slug' => 'my-new-publication-',
            'status_id' => Publication::STATUS_DRAFT,
            'category' => [
                '@type' => 'UserPublicationCategory',
                'id' => $category->id,
                'title' => 'News',
                'slug' => 'news',
            ],
            'language' => 'en',
            'translation_languages' => [],
            'tags' => [],
        ]);
    }

    public function test_a_title_with_no_letter_nor_digit_gives_a_draft_with_a_slug(): void
    {
        $publicationRepository = self::getContainer()->get(PublicationRepository::class);
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => '???',
            'categoryId' => $category->id,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $publications = $publicationRepository->findBy(['author' => $user]);
        $this->assertCount(1, $publications);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserPublicationEdit',
            '@id' => '/api/user/publications/' . $publications[0]->id . '/edit',
            '@type' => 'UserPublicationEdit',
            'id' => $publications[0]->id,
            'title' => '???',
            'slug' => 'article-',
            'status_id' => Publication::STATUS_DRAFT,
            'category' => [
                '@type' => 'UserPublicationCategory',
                'id' => $category->id,
                'title' => 'News',
                'slug' => 'news',
            ],
            'language' => 'fr',
            'translation_languages' => [],
            'tags' => [],
        ]);
    }

    public function test_create_publication_refuses_a_title_longer_than_its_column(): void
    {
        $publicationRepository = self::getContainer()->get(PublicationRepository::class);
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => str_repeat('é', 256),
            'categoryId' => $category->id,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/ConstraintViolation',
            '@id' => '/api/validation_errors/' . Length::TOO_LONG_ERROR,
            '@type' => 'ConstraintViolation',
            'status' => 422,
            'violations' => [
                ['propertyPath' => 'title', 'message' => 'Le titre ne peut pas dépasser 255 caractères', 'code' => Length::TOO_LONG_ERROR],
            ],
            'detail' => 'title: Le titre ne peut pas dépasser 255 caractères',
            'description' => 'title: Le titre ne peut pas dépasser 255 caractères',
            'type' => '/validation_errors/' . Length::TOO_LONG_ERROR,
            'title' => 'An error occurred',
        ]);
        $this->assertCount(0, $publicationRepository->findBy(['author' => $user]));
    }

    public function test_create_publication_validation_error_empty_title(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => '',
            'categoryId' => $category->id,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_create_publication_validation_error_short_title(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => 'ab',
            'categoryId' => $category->id,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_create_publication_validation_error_missing_category(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => 'My New Publication',
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_create_publication_invalid_category(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest('POST', '/api/user/publications', [
            'title' => 'My New Publication',
            'categoryId' => 999999,
        ], ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }
}
