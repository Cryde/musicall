<?php

declare(strict_types=1);

namespace App\Tests\Api\Admin\Publication;

use App\Entity\Publication;
use App\Repository\PublicationRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\Metric\ViewCacheFactory;
use App\Tests\Factory\Publication\PublicationFactory;
use App\Tests\Factory\Publication\PublicationSubCategoryFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class PublicationApproveTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_approve_publication(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        // this one should be kept as DRAFT :
        $draft = PublicationFactory::new(['author' => $admin, 'status' => Publication::STATUS_DRAFT, 'subCategory' => $sub])->create();

        $viewCache = ViewCacheFactory::new(['count' => 123])->create();
        $publication = PublicationFactory::new([
            'author'              => $admin,
            'content'             => 'publication_content',
            'creationDatetime'    => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2020-01-02T02:03:04+00:00'),
            'editionDatetime'     => \DateTime::createFromFormat(\DateTimeInterface::ATOM, '2021-01-02T02:03:04+00:00'),
            'publicationDatetime' => null,
            'shortDescription'    => 'Petite description de la publication',
            'slug'                => 'titre-de-la-publication',
            'status'              => Publication::STATUS_PENDING,
            'subCategory'         => $sub,
            'title'               => 'Titre de la publication',
            'type'                => Publication::TYPE_TEXT,
            'viewCache'           => $viewCache,
        ])->create();

        $this->assertSame(Publication::STATUS_PENDING, $publication->status);
        $this->assertNull($publication->publicationDatetime);

        $publicationId = $publication->id;
        $draftId = $draft->id;

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/admin/publications/' . $publicationId . '/approve', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
        ], '{}');
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        /** @var PublicationRepository $publicationRepository */
        $publicationRepository = static::getContainer()->get(PublicationRepository::class);
        $refreshedDraft = $publicationRepository->find($draftId);
        $refreshedPublication = $publicationRepository->find($publicationId);

        $this->assertSame(Publication::STATUS_DRAFT, $refreshedDraft->status);
        $this->assertSame(Publication::STATUS_ONLINE, $refreshedPublication->status);
        $this->assertNotNull($refreshedPublication->publicationDatetime);
    }

    public function test_an_approved_publication_always_has_a_slug(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();
        $category = PublicationSubCategoryFactory::new()->asChronique()->create();
        $publicationId = PublicationFactory::new()->create([
            'author' => $admin,
            'subCategory' => $category,
            'status' => Publication::STATUS_PENDING,
            'title' => '???',
            'slug' => 'brouillon-',
        ])->id;

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/admin/publications/' . $publicationId . '/approve', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
        ], '{}');

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->assertSame('article', static::getContainer()->get(PublicationRepository::class)->find($publicationId)->slug);
    }

    public function test_approve_publication_with_no_admin(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $publication = PublicationFactory::new(['author' => $user, 'status' => Publication::STATUS_PENDING, 'subCategory' => $sub])->create();

        $this->client->loginUser($user);
        $this->client->request('POST', '/api/admin/publications/' . $publication->id . '/approve', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
        ], '{}');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function test_approve_publication_not_logged(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();

        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $publication = PublicationFactory::new(['author' => $user, 'status' => Publication::STATUS_PENDING, 'subCategory' => $sub])->create();

        $this->client->request('POST', '/api/admin/publications/' . $publication->id . '/approve', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
        ], '{}');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function test_approve_publication_already_online(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $publication = PublicationFactory::new([
            'author' => $admin,
            'status' => Publication::STATUS_ONLINE,
            'subCategory' => $sub,
        ])->create();

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/admin/publications/' . $publication->id . '/approve', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
        ], '{}');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            '@context'    => '/api/contexts/Error',
            '@id'         => '/api/errors/400',
            '@type'       => 'Error',
            'title'       => 'An error occurred',
            'detail'      => 'Only pending publications can be approved',
            'status'      => 400,
            'type'        => '/errors/400',
            'description' => 'Only pending publications can be approved',
        ]);
    }

    public function test_approve_publication_draft(): void
    {
        $admin = UserFactory::new()->asAdminUser()->create();

        $sub = PublicationSubCategoryFactory::new()->asChronique()->create();
        $publication = PublicationFactory::new([
            'author' => $admin,
            'status' => Publication::STATUS_DRAFT,
            'subCategory' => $sub,
        ])->create();

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/admin/publications/' . $publication->id . '/approve', [], [], [
            'CONTENT_TYPE' => 'application/ld+json',
        ], '{}');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            '@context'    => '/api/contexts/Error',
            '@id'         => '/api/errors/400',
            '@type'       => 'Error',
            'title'       => 'An error occurred',
            'detail'      => 'Only pending publications can be approved',
            'status'      => 400,
            'type'        => '/errors/400',
            'description' => 'Only pending publications can be approved',
        ]);
    }
}
