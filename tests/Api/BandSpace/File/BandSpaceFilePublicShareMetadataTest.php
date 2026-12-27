<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Entity\User;
use App\Enum\BandSpace\Role;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileShareFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceFilePublicShareMetadataTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;
    use ClockSensitiveTrait;

    public function test_returns_metadata_for_unprotected_share(): void
    {
        // Pinned so expiry_datetime can be asserted exactly: the serializer formats it, not the provider.
        ['token' => $token] = $this->setupShare(expiry: new \DateTimeImmutable('2099-03-01T10:00:00+00:00'));

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFilePublicShareMetadata',
            '@id' => '/api/shares/' . $token . '/metadata',
            '@type' => 'BandSpaceFilePublicShareMetadata',
            'token' => $token,
            'original_name' => 'doc.txt',
            'size' => 42,
            'mime_type' => 'text/plain',
            'expiry_datetime' => '2099-03-01T10:00:00+00:00',
            'has_password' => false,
        ]);
    }

    public function test_returns_has_password_true_for_protected_share(): void
    {
        ['token' => $token] = $this->setupShare(passwordPlain: 'p@ss');

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertTrue($response['has_password']);
    }

    public function test_unknown_token_returns_404(): void
    {
        $this->client->jsonRequest('GET', '/api/shares/totally-fake-token/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Lien de partage introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Lien de partage introuvable',
        ]);
    }

    public function test_revoked_share_returns_410(): void
    {
        ['token' => $token] = $this->setupShare(revoke: true);

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_GONE);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/410',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce lien de partage a été révoqué',
            'status' => 410,
            'type' => '/errors/410',
            'description' => 'Ce lien de partage a été révoqué',
        ]);
    }

    public function test_expired_share_returns_410(): void
    {
        ['token' => $token] = $this->setupShare(expiry: new \DateTimeImmutable('-1 hour'));

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_GONE);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/410',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce lien de partage a expiré',
            'status' => 410,
            'type' => '/errors/410',
            'description' => 'Ce lien de partage a expiré',
        ]);
    }

    #[TestWith(['2026-06-15 09:59:59'], 'expired a second ago')]
    #[TestWith(['2026-06-15 10:00:00'], 'expires now')]
    public function test_a_share_is_closed_from_the_second_it_expires(string $expiry): void
    {
        self::mockTime('2026-06-15 10:00:00');
        ['token' => $token] = $this->setupShare(expiry: new \DateTimeImmutable($expiry));

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_GONE);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/410',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce lien de partage a expiré',
            'status' => 410,
            'type' => '/errors/410',
            'description' => 'Ce lien de partage a expiré',
        ]);
    }

    public function test_a_share_is_still_open_one_second_before_it_expires(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        ['token' => $token] = $this->setupShare(expiry: new \DateTimeImmutable('2026-06-15 10:00:01'));

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFilePublicShareMetadata',
            '@id' => '/api/shares/' . $token . '/metadata',
            '@type' => 'BandSpaceFilePublicShareMetadata',
            'token' => $token,
            'original_name' => 'doc.txt',
            'size' => 42,
            'mime_type' => 'text/plain',
            'expiry_datetime' => '2026-06-15T10:00:01+00:00',
            'has_password' => false,
        ]);
    }

    public function test_file_in_the_trash_returns_404(): void
    {
        ['token' => $token] = $this->setupShare(inTrash: true);

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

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

    public function test_file_without_version_returns_404(): void
    {
        ['token' => $token] = $this->setupShare(hasVersion: false);

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Aucune version disponible pour ce fichier',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Aucune version disponible pour ce fichier',
        ]);
    }

    public function test_space_pending_deletion_returns_404_until_it_is_restored(): void
    {
        ['bandSpace' => $bandSpace, 'token' => $token, 'owner' => $owner] = $this->setupShare(
            expiry: new \DateTimeImmutable('2099-03-01T10:00:00+00:00'),
            pendingDeletion: true,
        );

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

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

        // A Bearer, because loginUser() only signs in the first request of a test.
        $jwt = self::getContainer()->get(JWTTokenManagerInterface::class)->create($owner);
        $this->client->jsonRequest('POST', '/api/band_spaces/' . $bandSpace->id . '/restore', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwt,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFilePublicShareMetadata',
            '@id' => '/api/shares/' . $token . '/metadata',
            '@type' => 'BandSpaceFilePublicShareMetadata',
            'token' => $token,
            'original_name' => 'doc.txt',
            'size' => 42,
            'mime_type' => 'text/plain',
            'expiry_datetime' => '2099-03-01T10:00:00+00:00',
            'has_password' => false,
        ]);
    }

    /** A link that is over for good keeps its 410: restoring the space would not bring it back. */
    public function test_expired_share_of_a_space_pending_deletion_returns_410(): void
    {
        ['token' => $token] = $this->setupShare(expiry: new \DateTimeImmutable('-1 hour'), pendingDeletion: true);

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_GONE);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/410',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce lien de partage a expiré',
            'status' => 410,
            'type' => '/errors/410',
            'description' => 'Ce lien de partage a expiré',
        ]);
    }

    public function test_requests_are_limited_per_address(): void
    {
        ['token' => $token] = $this->setupShare();
        self::getContainer()->get('limiter.band_space_file_share_access')->create('127.0.0.1')->consume(60);

        $this->client->jsonRequest('GET', '/api/shares/' . $token . '/metadata', [], [
            'CONTENT_TYPE' => 'application/ld+json',
            'HTTP_ACCEPT' => 'application/ld+json',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/429',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Rate Limit Exceeded',
            'status' => 429,
            'type' => '/errors/429',
            'description' => 'Rate Limit Exceeded',
        ]);
    }

    /**
     * @return array{bandSpace: \App\Entity\BandSpace\BandSpace, token: string, owner: User}
     */
    private function setupShare(
        bool $revoke = false,
        ?\DateTimeImmutable $expiry = null,
        ?string $passwordPlain = null,
        bool $inTrash = false,
        bool $hasVersion = true,
        bool $pendingDeletion = false,
    ): array {
        $owner = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create([
            'deletionScheduledDatetime' => $pendingDeletion ? new \DateTimeImmutable('+30 days') : null,
        ]);
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner, 'role' => Role::Admin])->create();

        $file = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $owner,
            'originalName' => 'doc.txt',
            'archiveDatetime' => $inTrash ? new \DateTimeImmutable('-1 hour') : null,
        ])->create();

        $version = BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $file,
            'versionNumber' => 1,
            'createdBy' => $owner,
            'mimeType' => 'text/plain',
            'size' => 42,
        ])->create();

        $file->currentVersion = $hasVersion ? $version : null;

        $token = bin2hex(random_bytes(16));
        $attributes = [
            'bandSpaceFile' => $file,
            'createdBy' => $owner,
            'expiryDatetime' => $expiry ?? new \DateTimeImmutable('+1 day'),
        ];
        if ($revoke) {
            $attributes['revocationDatetime'] = new \DateTimeImmutable('-1 hour');
        }
        if ($passwordPlain !== null) {
            $hasher = self::getContainer()->get(PasswordHasherFactoryInterface::class)->getPasswordHasher(User::class);
            $attributes['passwordHash'] = $hasher->hash($passwordPlain);
        }
        BandSpaceFileShareFactory::createOneWithToken($token, $attributes);

        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return ['bandSpace' => $bandSpace, 'token' => $token, 'owner' => $owner];
    }
}
