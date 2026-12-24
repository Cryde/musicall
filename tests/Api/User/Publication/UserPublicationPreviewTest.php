<?php

declare(strict_types=1);

namespace App\Tests\Api\User\Publication;

use App\Entity\Publication;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class UserPublicationPreviewTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_preview_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->client->request('GET', '/api/user/publications/' . $publication->id . '/preview');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_preview_draft_success(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'testauthor']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Test Draft Publication',
            'slug' => 'test-draft-publication',
            'shortDescription' => 'Short desc',
            'content' => '<p>Test content</p>',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications/' . $publication->id . '/preview');
        $this->assertResponseIsSuccessful();

        $response = $this->getResponseAsArray();
        $this->assertSame('UserPublicationPreview', $response['@type']);
        $this->assertSame($publication->id, $response['id']);
        $this->assertSame('Test Draft Publication', $response['title']);
        $this->assertSame('test-draft-publication', $response['slug']);
        $this->assertSame('Short desc', $response['short_description']);
        $this->assertSame('<p>Test content</p>', $response['content']);
        $this->assertSame(Publication::STATUS_DRAFT, $response['status_id']);
        $this->assertSame($category->id, $response['category']['id']);
        $this->assertSame('News', $response['category']['title']);
        $this->assertSame('testauthor', $response['author']['username']);
    }

    /** The preview reads as the article will once online (#1580). */
    public function test_preview_shows_the_videos_and_the_formatting(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'testauthor']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Test Draft Publication',
            'slug' => 'test-draft-publication',
            'shortDescription' => 'Short desc',
            'content' => '<h3 style="text-align: right">Un titre</h3>'
                . '<p style="text-align: left">Un mot <u>souligné</u>, un <s>barré</s> et <code>du code</code></p>'
                . "<pre><code>ligne 1\nligne 2</code></pre>"
                . '<div data-youtube-video=""><iframe width="640" height="480" allowfullscreen="true" src="https://www.youtube-nocookie.com/embed/ROTwFlTS9kY"></iframe></div>',
            'status' => Publication::STATUS_DRAFT,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications/' . $publication->id . '/preview');

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/UserPublicationPreview',
            '@id' => '/api/user/publications/' . $publication->id . '/preview',
            '@type' => 'UserPublicationPreview',
            'id' => $publication->id,
            'title' => 'Test Draft Publication',
            'slug' => 'test-draft-publication',
            'short_description' => 'Short desc',
            'content' => '<h3 style="text-align: right">Un titre</h3>'
                . '<p style="text-align: left">Un mot <u>souligné</u>, un <s>barré</s> et <code>du code</code></p>'
                . "<pre><code>ligne 1\nligne 2</code></pre>"
                . '<div data-youtube-video><iframe allowfullscreen="true" src="https://www.youtube-nocookie.com/embed/ROTwFlTS9kY"></iframe></div>',
            'status_id' => Publication::STATUS_DRAFT,
            'category' => [
                '@type' => 'UserPublicationCategory',
                'id' => $category->id,
                'title' => 'News',
                'slug' => $category->slug,
            ],
            'author' => [
                '@type' => 'UserPublicationPreviewAuthor',
                'username' => 'testauthor',
                'display_name' => 'testauthor',
            ],
        ]);
    }

    public function test_preview_pending_success(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'pendingauthor']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'title' => 'Test Pending Publication',
            'slug' => 'test-pending-publication',
            'shortDescription' => 'Pending short desc',
            'content' => '<p>Pending content</p>',
            'status' => Publication::STATUS_PENDING,
            'type' => Publication::TYPE_TEXT,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications/' . $publication->id . '/preview');
        $this->assertResponseIsSuccessful();

        $response = $this->getResponseAsArray();
        $this->assertSame('UserPublicationPreview', $response['@type']);
        $this->assertSame($publication->id, $response['id']);
        $this->assertSame('Test Pending Publication', $response['title']);
        $this->assertSame(Publication::STATUS_PENDING, $response['status_id']);
        $this->assertSame('pendingauthor', $response['author']['username']);
    }

    public function test_preview_not_owner(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create(['username' => 'owner', 'email' => 'owner@test.com']);
        $otherUser = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $owner,
            'subCategory' => $category,
            'status' => Publication::STATUS_DRAFT,
        ]);

        $this->client->loginUser($otherUser);
        $this->client->request('GET', '/api/user/publications/' . $publication->id . '/preview');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_preview_online_publication_forbidden(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $category = PublicationSubCategoryFactory::new()->asNews()->create();
        $publication = PublicationFactory::new()->create([
            'author' => $user,
            'subCategory' => $category,
            'status' => Publication::STATUS_ONLINE,
        ]);

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications/' . $publication->id . '/preview');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_preview_not_found(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $this->client->loginUser($user);
        $this->client->request('GET', '/api/user/publications/999999/preview');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

}
