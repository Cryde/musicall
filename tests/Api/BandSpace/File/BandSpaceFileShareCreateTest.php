<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\Role;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\BandSpaceFileShareRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceFileShareCreateTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_admin_creates_share_returns_one_time_share_url(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $expiry = (new \DateTimeImmutable('+7 days'))->format(\DateTimeInterface::ATOM);

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            ['expiryDatetime' => $expiry],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $response = $this->getResponseAsArray();

        $this->assertArrayHasKey('share_url', $response);
        $this->assertMatchesRegularExpression(
            '#^https?://[^/]+/shares/[A-Za-z0-9_\-]+$#',
            $response['share_url'],
        );
        $this->assertSame($expiry, $response['expiry_datetime']);
        $this->assertFalse($response['has_password']);
        $this->assertNotEmpty($response['share_id']);

        /** @var BandSpaceFileShareRepository $repo */
        $repo = self::getContainer()->get(BandSpaceFileShareRepository::class);
        $shares = $repo->findBy(['bandSpaceFile' => $file]);
        $this->assertCount(1, $shares);
        $this->assertNull($shares[0]->passwordHash);
        $this->assertSame(64, strlen($shares[0]->tokenHash));

        /** @var BandSpaceActivityRepository $activityRepo */
        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findForResource($bandSpace, BandSpaceModule::File, $file->id);
        $shared = array_values(array_filter($activities, fn (\App\Entity\BandSpace\BandSpaceActivity $a): bool => $a->type === 'shared'));
        $this->assertCount(1, $shared);
        $this->assertFalse($shared[0]->payload['has_password']);
    }

    public function test_admin_creates_share_with_password(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            [
                'expiryDatetime' => (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM),
                'password' => 'secret-pwd',
            ],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $response = $this->getResponseAsArray();
        $this->assertTrue($response['has_password']);

        /** @var BandSpaceFileShareRepository $repo */
        $repo = self::getContainer()->get(BandSpaceFileShareRepository::class);
        $shares = $repo->findBy(['bandSpaceFile' => $file]);
        $this->assertNotNull($shares[0]->passwordHash);
        $this->assertNotSame('secret-pwd', $shares[0]->passwordHash);
    }

    public function test_non_admin_member_returns_403(): void
    {
        $member = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member, 'role' => Role::User])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $member])->create();

        $this->client->loginUser($member);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            ['expiryDatetime' => (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM)],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Tu dois être administrateur pour effectuer cette action',
            'status' => 403,
            'type' => '/errors/403',
            'description' => 'Tu dois être administrateur pour effectuer cette action',
        ]);
    }

    public function test_non_member_returns_403(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create(['username' => 'admin', 'email' => 'admin@test.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $this->client->loginUser($other);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            ['expiryDatetime' => (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM)],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/403',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Tu n'es pas membre de ce Band Space",
            'status' => 403,
            'type' => '/errors/403',
            'description' => "Tu n'es pas membre de ce Band Space",
        ]);
    }

    public function test_unknown_file_returns_404(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/00000000-0000-0000-0000-000000000000/shares',
            ['expiryDatetime' => (new \DateTimeImmutable('+1 day'))->format(\DateTimeInterface::ATOM)],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Fichier introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Fichier introuvable',
        ]);
    }

    public function test_expiry_in_past_returns_422(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            ['expiryDatetime' => (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM)],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "La date d'expiration doit être dans le futur",
            'status' => 422,
            'type' => '/errors/422',
            'description' => "La date d'expiration doit être dans le futur",
        ]);
    }

    #[TestWith(['2026-06-15T09:59:59+00:00'], 'a second ago')]
    #[TestWith(['2026-06-15T10:00:00+00:00'], 'now')]
    public function test_an_expiry_that_is_not_after_now_returns_422(string $expiry): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            ['expiryDatetime' => $expiry],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "La date d'expiration doit être dans le futur",
            'status' => 422,
            'type' => '/errors/422',
            'description' => "La date d'expiration doit être dans le futur",
        ]);
    }

    public function test_an_expiry_one_second_after_now_is_accepted(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            ['expiryDatetime' => '2026-06-15T10:00:01+00:00'],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $share = self::getContainer()->get(BandSpaceFileShareRepository::class)->findOneBy(['bandSpaceFile' => $file]);
        $this->assertSame('2026-06-15T10:00:00+00:00', $share->creationDatetime->format(\DATE_ATOM));
        // Random on each call: the id of an output that has none, and the token of the link.
        ['@id' => $generatedId, 'share_url' => $shareUrl] = $this->getResponseAsArray();
        $this->assertSame($share->tokenHash, hash('sha256', basename($shareUrl)));
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFileShareCreated',
            '@id' => $generatedId,
            '@type' => 'BandSpaceFileShareCreated',
            'share_id' => (string) $share->id,
            'share_url' => $shareUrl,
            'expiry_datetime' => '2026-06-15T10:00:01+00:00',
            'has_password' => false,
        ]);
    }

    public function test_missing_expiry_returns_422(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin])->create();

        $this->client->loginUser($admin);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/shares',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
