<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Entity\User;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\Role;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\BandSpaceFileShareRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileShareFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceFilePublicShareDownloadTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const string FILE_CONTENT = "Public-share download payload\n";

    public function test_public_download_streams_correct_bytes(): void
    {
        $this->client->disableReboot();
        ['bandSpace' => $bandSpace, 'file' => $file, 'token' => $token] = $this->setupShare();

        $this->client->request('GET', '/api/shares/' . $token . '/download');

        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('text/plain', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $this->assertStringContainsString(
            'attachment; filename=doc.txt',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
        $this->assertSame('nosniff', $this->client->getResponse()->headers->get('X-Content-Type-Options'));
        $this->assertSame(self::FILE_CONTENT, $this->client->getInternalResponse()->getContent());
    }

    public function test_public_download_increments_access_count_and_records_activity(): void
    {
        $this->client->disableReboot();
        ['bandSpace' => $bandSpace, 'file' => $file, 'token' => $token, 'shareId' => $shareId, 'fileId' => $fileId] = $this->setupShare();

        $this->client->request('GET', '/api/shares/' . $token . '/download');
        $this->assertResponseIsSuccessful();

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);
        /** @var BandSpaceFileShareRepository $repo */
        $repo = self::getContainer()->get(BandSpaceFileShareRepository::class);
        $reloaded = $repo->find($shareId);
        $this->assertNotNull($reloaded);
        $this->assertSame(1, $reloaded->accessCount);
        $this->assertNotNull($reloaded->lastAccessDatetime);

        /** @var BandSpaceActivityRepository $activityRepo */
        $activityRepo = self::getContainer()->get(BandSpaceActivityRepository::class);
        $activities = $activityRepo->findForResource($bandSpace, BandSpaceModule::File, $fileId);
        $accessed = array_values(array_filter($activities, fn (\App\Entity\BandSpace\BandSpaceActivity $a): bool => $a->type === 'public_accessed'));
        $this->assertCount(1, $accessed);
        $this->assertNull($accessed[0]->actor);
        $this->assertSame(['share_id' => $shareId], $accessed[0]->payload);
    }

    /** Chrome resumes with If-Range, Firefox with If-Match. */
    #[TestWith(['HTTP_IF_RANGE'])]
    #[TestWith(['HTTP_IF_MATCH'])]
    public function test_a_download_cut_and_resumed_counts_as_one_access(string $etagHeader): void
    {
        $this->client->disableReboot();
        ['token' => $token, 'shareId' => $shareId, 'fileId' => $fileId] = $this->setupShare();

        $this->client->request('GET', '/api/shares/' . $token . '/download');
        $this->assertResponseIsSuccessful();
        $etag = (string) $this->client->getResponse()->headers->get('ETag');

        $this->client->request('GET', '/api/shares/' . $token . '/download', server: ['HTTP_RANGE' => 'bytes=7-', $etagHeader => $etag]);

        $this->assertResponseStatusCodeSame(Response::HTTP_PARTIAL_CONTENT);
        $this->assertSame(substr(self::FILE_CONTENT, 7), $this->client->getInternalResponse()->getContent());
        $this->assertCountedOnce($shareId, $fileId);
    }

    public function test_the_etag_of_another_link_does_not_hide_an_access(): void
    {
        $this->client->disableReboot();
        ['file' => $file, 'owner' => $owner, 'token' => $token, 'shareId' => $shareId] = $this->setupShare();
        BandSpaceFileShareFactory::createOneWithToken('another-link', ['bandSpaceFile' => $file, 'createdBy' => $owner]);

        $this->client->request('GET', '/api/shares/another-link/download');
        $this->assertResponseIsSuccessful();
        $etag = (string) $this->client->getResponse()->headers->get('ETag');

        $this->client->request('GET', '/api/shares/' . $token . '/download', server: ['HTTP_RANGE' => 'bytes=1-', 'HTTP_IF_RANGE' => $etag]);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSame(1, self::getContainer()->get(BandSpaceFileShareRepository::class)->find($shareId)?->accessCount);
    }

    /** The first byte of a file is worth nothing: skipping it must not be a way to download unseen. */
    public function test_a_range_that_names_no_etag_counts_as_an_access(): void
    {
        $this->client->disableReboot();
        ['token' => $token, 'shareId' => $shareId, 'fileId' => $fileId] = $this->setupShare();

        $this->client->request('GET', '/api/shares/' . $token . '/download', server: ['HTTP_RANGE' => 'bytes=1-']);

        $this->assertResponseStatusCodeSame(Response::HTTP_PARTIAL_CONTENT);
        $this->assertCountedOnce($shareId, $fileId);
    }

    public function test_feed_lists_a_download_with_nothing_but_its_share(): void
    {
        ['bandSpace' => $bandSpace, 'token' => $token, 'shareId' => $shareId, 'fileId' => $fileId, 'owner' => $owner] = $this->setupShare();

        $this->client->request('GET', '/api/shares/' . $token . '/download');
        $this->assertResponseIsSuccessful();

        $activity = self::getContainer()->get(BandSpaceActivityRepository::class)->findOneBy(['resourceId' => $fileId]);
        $this->assertNotNull($activity);

        // A Bearer, because loginUser() only signs in the first request of a test.
        $jwt = self::getContainer()->get(JWTTokenManagerInterface::class)->create($owner);
        $this->client->jsonRequest('GET', '/api/band_spaces/' . $bandSpace->id . '/activities', [], [
            'HTTP_ACCEPT' => 'application/ld+json',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $jwt,
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceActivity',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/activities',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpace->id . '/activities/' . $activity->id,
                    '@type' => 'BandSpaceActivity',
                    'id' => $activity->id,
                    'band_space_id' => $bandSpace->id,
                    'module' => 'file',
                    'resource_id' => $fileId,
                    'resource_available' => true,
                    'type' => 'public_accessed',
                    'payload' => ['share_id' => $shareId],
                    'actor' => null,
                    'creation_datetime' => $activity->creationDatetime->format(\DateTimeInterface::ATOM),
                ],
            ],
        ]);
    }

    public function test_unknown_token_returns_404(): void
    {
        $this->client->request('GET', '/api/shares/totally-fake-token/download');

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

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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

    public function test_file_in_the_trash_returns_404(): void
    {
        ['token' => $token] = $this->setupShare(inTrash: true);

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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
        $this->client->disableReboot();
        ['bandSpace' => $bandSpace, 'token' => $token, 'owner' => $owner] = $this->setupShare(pendingDeletion: true);

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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

        $this->client->request('GET', '/api/shares/' . $token . '/download');

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::FILE_CONTENT, $this->client->getInternalResponse()->getContent());
    }

    public function test_space_pending_deletion_returns_404_before_asking_for_the_password(): void
    {
        ['token' => $token] = $this->setupShare(passwordPlain: 'p@ss', pendingDeletion: true);

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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

    public function test_requests_are_limited_per_address(): void
    {
        ['token' => $token] = $this->setupShare();
        self::getContainer()->get('limiter.band_space_file_share_access')->create('127.0.0.1')->consume(60);

        $this->client->request('GET', '/api/shares/' . $token . '/download');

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

    public function test_password_required_returns_401_when_missing(): void
    {
        ['token' => $token] = $this->setupShare(passwordPlain: 'p@ss');

        $this->client->request('GET', '/api/shares/' . $token . '/download');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/401',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Mot de passe requis',
            'status' => 401,
            'type' => '/errors/401',
            'description' => 'Mot de passe requis',
        ]);
    }

    public function test_password_correct_succeeds(): void
    {
        $this->client->disableReboot();
        ['token' => $token] = $this->setupShare(passwordPlain: 'p@ss');

        $this->client->request('GET', '/api/shares/' . $token . '/download', [], [], ['HTTP_X_SHARE_PASSWORD' => 'p@ss']);

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::FILE_CONTENT, $this->client->getInternalResponse()->getContent());
    }

    public function test_password_wrong_returns_401(): void
    {
        ['token' => $token] = $this->setupShare(passwordPlain: 'p@ss');

        $this->client->request('GET', '/api/shares/' . $token . '/download', [], [], ['HTTP_X_SHARE_PASSWORD' => 'wrong']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/401',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Mot de passe incorrect',
            'status' => 401,
            'type' => '/errors/401',
            'description' => 'Mot de passe incorrect',
        ]);
    }

    private function assertCountedOnce(string $shareId, string $fileId): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->assertSame(1, self::getContainer()->get(BandSpaceFileShareRepository::class)->find($shareId)?->accessCount);
        $this->assertCount(1, self::getContainer()->get(BandSpaceActivityRepository::class)->findBy(['resourceId' => $fileId, 'type' => 'public_accessed']));
    }

    /**
     * @return array{bandSpace: \App\Entity\BandSpace\BandSpace, file: \App\Entity\BandSpace\BandSpaceFile, token: string, shareId: string, fileId: string, owner: User}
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

        $storagePath = 'share-test-' . bin2hex(random_bytes(4)) . '.txt';
        $version = BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $file,
            'versionNumber' => 1,
            'createdBy' => $owner,
            'mimeType' => 'text/plain',
            'size' => strlen(self::FILE_CONTENT),
            'storagePath' => $storagePath,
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
        $share = BandSpaceFileShareFactory::createOneWithToken($token, $attributes);

        self::getContainer()->get(EntityManagerInterface::class)->flush();

        /** @var FilesystemOperator $fs */
        $fs = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $fs->write('/band_space_files/' . $bandSpace->id . '/' . $storagePath, self::FILE_CONTENT);

        return [
            'bandSpace' => $bandSpace,
            'file' => $file,
            'token' => $token,
            'shareId' => $share->id,
            'fileId' => $file->id,
            'owner' => $owner,
        ];
    }
}
