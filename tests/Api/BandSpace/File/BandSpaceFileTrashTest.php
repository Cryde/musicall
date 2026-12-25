<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceActivity;
use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\User;
use App\Enum\BandSpace\BandSpaceFileActivityType;
use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\Role;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\BandSpaceFileRepository;
use App\Repository\BandSpace\BandSpaceFileShareRepository;
use App\Repository\BandSpace\BandSpaceFileVersionRepository;
use App\Service\BandSpace\Chat\ChatMediaStore;
use App\Service\BandSpace\File\BandSpaceFileSourceTypes;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileAttachmentFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileShareFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileVersionFactory;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToDeleteFile;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The trash: deleting a file only archives it, so these three endpoints are what make the 30 day grace
 * period usable instead of a slow, silent loss.
 */
#[ResetDatabase]
class BandSpaceFileTrashTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    private const array HEADERS = ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'];
    private const string CONTENT = "trash test content\n";

    public function test_the_archived_collection_lists_only_the_trash(): void
    {
        [$admin, $bandSpace, $archived] = $this->setupArchivedFile(archivedAt: new \DateTimeImmutable('2026-07-02T09:00:00+00:00'));
        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin, 'originalName' => 'live.txt'])->create();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/files?archived=true', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(1, $response['totalItems']);
        $this->assertSame('archived.txt', $response['member'][0]['original_name']);
        $this->assertSame('2026-07-02T09:00:00+00:00', $response['member'][0]['archive_datetime']);
        // Derived from band_space.file_retention_days, which is 30.
        $this->assertSame('2026-08-01T09:00:00+00:00', $response['member'][0]['purge_datetime']);
    }

    /** Left there by a storage that refused to delete it, until app:band-space:purge tries again (#1576). */
    #[TestWith(['discard'], 'the media of a deleted message')]
    #[TestWith(['discardUnsent'], 'the media of a message that could not be sent')]
    public function test_the_trash_does_not_list_the_chat_media_the_storage_kept(string $discard): void
    {
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        [$admin, $bandSpace, $archived] = $this->setupArchivedFile(archivedAt: new \DateTimeImmutable('2026-07-02T09:00:00+00:00'));
        $this->leaveChatMediaInStorage($discard, $storage, $bandSpace, $admin);
        // Put in the trash from Files, its message still there.
        $fromLiveMessage = BandSpaceFileFactory::createOne(['bandSpace' => $bandSpace, 'createdBy' => $admin, 'originalName' => 'live-message.webp', 'archiveDatetime' => new \DateTimeImmutable('2026-07-03T09:00:00+00:00')]);
        $messageId = $this->sendInTheChat($fromLiveMessage);

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/files?archived=true&sort=name&order=asc', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $filesUri = '/api/band_spaces/' . $bandSpace->id . '/files';
        $createdBy = ['id' => $admin->id, 'username' => 'base_admin', 'display_name' => 'base_admin', 'profile_picture_url' => null];
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFile',
            '@id' => $filesUri,
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => $filesUri . '/' . $archived->id,
                    '@type' => 'BandSpaceFile',
                    'id' => $archived->id,
                    'band_space_id' => $bandSpace->id,
                    'original_name' => 'archived.txt',
                    'size' => 19,
                    'mime_type' => 'text/plain',
                    'folder_id' => null,
                    'folder_path' => [],
                    'tags' => [],
                    'attachments' => [],
                    'current_version_id' => $archived->currentVersion?->id,
                    'current_version_number' => 1,
                    'version_count' => 1,
                    'created_by' => $createdBy,
                    'download_url' => $filesUri . '/' . $archived->id . '/download',
                    'creation_datetime' => $archived->creationDatetime->format(\DateTimeInterface::ATOM),
                    'update_datetime' => null,
                    'archive_datetime' => '2026-07-02T09:00:00+00:00',
                    'purge_datetime' => '2026-08-01T09:00:00+00:00',
                ],
                [
                    '@id' => $filesUri . '/' . $fromLiveMessage->id,
                    '@type' => 'BandSpaceFile',
                    'id' => $fromLiveMessage->id,
                    'band_space_id' => $bandSpace->id,
                    'original_name' => 'live-message.webp',
                    'size' => null,
                    'mime_type' => null,
                    'folder_id' => null,
                    'folder_path' => [],
                    'tags' => [],
                    'attachments' => [
                        ['source_type' => 'message', 'source_id' => $messageId, 'source_label' => 'Message du chat'],
                    ],
                    'current_version_id' => null,
                    'current_version_number' => null,
                    'version_count' => 0,
                    'created_by' => $createdBy,
                    'download_url' => $filesUri . '/' . $fromLiveMessage->id . '/download',
                    'creation_datetime' => $fromLiveMessage->creationDatetime->format(\DateTimeInterface::ATOM),
                    'update_datetime' => null,
                    'archive_datetime' => '2026-07-03T09:00:00+00:00',
                    'purge_datetime' => '2026-08-02T09:00:00+00:00',
                ],
            ],
            'view' => [
                '@id' => $filesUri . '?archived=true&order=asc&sort=name',
                '@type' => 'PartialCollectionView',
            ],
        ]);
    }

    #[TestWith(['discard'], 'the media of a deleted message')]
    #[TestWith(['discardUnsent'], 'the media of a message that could not be sent')]
    public function test_the_chat_media_the_storage_kept_cannot_be_restored(string $discard): void
    {
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        [$admin, $bandSpace] = $this->setupArchivedFile();
        $keptId = $this->leaveChatMediaInStorage($discard, $storage, $bandSpace, $admin);
        // The restore is a request of its own, with nothing loaded yet.
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $this->client->loginUser($entityManager->find(User::class, $admin->id));
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $keptId . '/restore', [], [], self::HEADERS);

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

    public function test_the_default_collection_still_hides_the_trash(): void
    {
        [$admin, $bandSpace] = $this->setupArchivedFile();
        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin, 'originalName' => 'live.txt'])->create();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/band_spaces/' . $bandSpace->id . '/files', [], [], ['HTTP_ACCEPT' => 'application/ld+json']);

        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertSame(1, $response['totalItems']);
        $this->assertSame('live.txt', $response['member'][0]['original_name']);
        $this->assertNull($response['member'][0]['archive_datetime']);
        $this->assertNull($response['member'][0]['purge_datetime']);
    }

    public function test_restoring_clears_the_archive_date_and_records_the_activity(): void
    {
        [$admin, $bandSpace, $file] = $this->setupArchivedFile();
        $fileId = (string) $file->id;

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $fileId . '/restore', [], [], self::HEADERS);

        $this->assertResponseIsSuccessful();
        $response = $this->getResponseAsArray();
        $this->assertNull($response['archive_datetime']);
        $this->assertNull($response['purge_datetime']);

        $reloaded = self::getContainer()->get(BandSpaceFileRepository::class)->findOneByIdAndBandSpace($fileId, $bandSpace);
        $this->assertNull($reloaded?->archiveDatetime);

        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::File, $fileId);
        $this->assertSame(BandSpaceFileActivityType::Restored->value, $activities[0]->type);
    }

    /**
     * Deleting a file revokes its share links. Restoring brings the file back, never the links: an
     * admin who deleted a rough mix to unshare it must not have the old public URL work again weeks
     * later because a bandmate pulled the file out of the trash.
     *
     * A guard rather than a reproducer: the restore endpoint never touched the shares, which is what
     * makes revoking on archive enough. Undoing the revocation here would silently give the fix back.
     */
    public function test_restoring_does_not_bring_a_revoked_share_link_back_to_life(): void
    {
        [$admin, $bandSpace, $file] = $this->setupArchivedFile();
        $fileId = (string) $file->id;

        $revokedAt = new \DateTimeImmutable('2026-07-01T08:00:00+00:00');
        $share = BandSpaceFileShareFactory::new([
            'bandSpaceFile' => $file,
            'createdBy' => $admin,
            'tokenHash' => hash('sha256', 'restored-file-token'),
            'expiryDatetime' => new \DateTimeImmutable('+90 days'),
            'revocationDatetime' => $revokedAt,
        ])->create();
        $shareId = $share->id;

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $fileId . '/restore', [], [], self::HEADERS);

        $this->assertResponseIsSuccessful();

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        \Zenstruck\Foundry\Persistence\refresh($bandSpace);

        $reloaded = self::getContainer()->get(BandSpaceFileRepository::class)->findOneByIdAndBandSpace($fileId, $bandSpace);
        $this->assertNull($reloaded?->archiveDatetime);

        /** @var BandSpaceFileShareRepository $shareRepo */
        $shareRepo = self::getContainer()->get(BandSpaceFileShareRepository::class);
        $this->assertSame(
            $revokedAt->format(\DATE_ATOM),
            $shareRepo->find($shareId)?->revocationDatetime?->format(\DATE_ATOM),
        );

        // And the restored file is not offered a live link again by the admin share list either.
        $this->assertCount(0, $shareRepo->findActiveByBandSpace($bandSpace, new \DateTimeImmutable()));
    }

    /**
     * The quota only counts non-archived files, so a restore puts the whole file back into usage. Without
     * this check a band could sit at its limit and still restore its way past it.
     */
    public function test_restoring_is_refused_when_it_would_exceed_the_quota(): void
    {
        [$admin, $bandSpace, $file] = $this->setupArchivedFile(sizeBytes: 900);
        // A quota with room for the live file but not for the archived one coming back.
        $bandSpace->quotaBytesOverride = 1000;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $live = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin, 'originalName' => 'live.txt'])->create();
        BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $live, 'versionNumber' => 1, 'createdBy' => $admin,
            'mimeType' => 'text/plain', 'size' => 900, 'storagePath' => 'live-' . bin2hex(random_bytes(4)) . '.txt',
        ])->create();

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/restore', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        // Asserting the body, not just the status: a 422 from any unrelated validator would otherwise
        // pass here, on the one test covering the quota rule.
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Quota de stockage dépassé : 900 o utilisés sur 1000 o autorisés, il manque 800 o pour ajouter 900 o.',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Quota de stockage dépassé : 900 o utilisés sur 1000 o autorisés, il manque 800 o pour ajouter 900 o.',
        ]);

        // Still in the trash.
        $reloaded = self::getContainer()->get(BandSpaceFileRepository::class)
            ->findOneByIdAndBandSpace((string) $file->id, $bandSpace);
        $this->assertNotNull($reloaded?->archiveDatetime);
    }

    public function test_restoring_a_file_that_is_not_in_the_trash_conflicts(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $live = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin, 'originalName' => 'live.txt'])->create();

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $live->id . '/restore', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Ce fichier n'est pas dans la corbeille",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "Ce fichier n'est pas dans la corbeille",
        ]);
    }

    public function test_permanent_delete_removes_the_file_its_versions_and_the_stored_object(): void
    {
        // The test filesystem adapter is `memory`, so it lives in the container. Without disableReboot the
        // kernel would restart between the request and the assertion, handing back an empty filesystem and
        // making "the object is gone" pass whether or not anything was deleted.
        $this->client->disableReboot();

        [$admin, $bandSpace, $file, $storagePath] = $this->setupArchivedFile();
        $fileId = (string) $file->id;
        $objectKey = '/band_space_files/' . $bandSpace->id . '/' . $storagePath;

        /** @var FilesystemOperator $fs */
        $fs = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $sentinelKey = '/band_space_files/' . $bandSpace->id . '/sentinel.txt';
        $fs->write($sentinelKey, 'untouched');
        $this->assertTrue($fs->fileExists($objectKey));

        $this->client->loginUser($admin);
        $this->client->request('DELETE', '/api/band_spaces/' . $bandSpace->id . '/files/' . $fileId . '/permanent', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->assertNull(self::getContainer()->get(BandSpaceFileRepository::class)->findOneByIdAndBandSpace($fileId, $bandSpace));
        // The sentinel proves this filesystem is the one the request wrote through, so the absence of the
        // object below means it was deleted rather than never there.
        $this->assertTrue($fs->fileExists($sentinelKey), 'The in-memory filesystem was reset, the next assertion would be vacuous');
        $this->assertFalse($fs->fileExists($objectKey), 'The stored object must be gone, not just the rows');
        $this->assertSame(0, self::getContainer()->get(BandSpaceFileVersionRepository::class)->count(['bandSpaceFile' => $fileId]));

        // The activity survives the row it points at, so the deletion stays auditable.
        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)
            ->findForResource($bandSpace, BandSpaceModule::File, $fileId);
        $this->assertSame(BandSpaceFileActivityType::Purged->value, $activities[0]->type);
    }

    public function test_a_permanent_delete_the_storage_refuses_leaves_the_file_in_the_trash(): void
    {
        $this->client->disableReboot();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        [$admin, $bandSpace, $file, $storagePath] = $this->setupArchivedFile();
        $fileId = (string) $file->id;
        $storage->refusesDeletions = true;

        $this->client->loginUser($admin);
        $this->client->request('DELETE', '/api/band_spaces/' . $bandSpace->id . '/files/' . $fileId . '/permanent', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_INTERNAL_SERVER_ERROR);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/500',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Internal Server Error',
            'status' => 500,
            'type' => '/errors/500',
            'description' => 'Internal Server Error',
        ]);

        $this->assertTrue($storage->fileExists('/band_space_files/' . $bandSpace->id . '/' . $storagePath));
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $kept = self::getContainer()->get(BandSpaceFileRepository::class)->findOneByIdAndBandSpace($fileId, $bandSpace);
        $this->assertNotNull($kept?->archiveDatetime);
        $this->assertSame($storagePath, $kept->currentVersion?->storagePath);
        // The band is only told of a deletion that happened.
        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)->findForResource($bandSpace, BandSpaceModule::File, $fileId);
        $this->assertSame([], array_map(static fn (BandSpaceActivity $activity): string => $activity->type, $activities));
    }

    /** The purge reads the file again, and leaves alone one that someone has just restored. */
    public function test_a_permanent_delete_overtaken_by_a_restore_conflicts_and_announces_nothing(): void
    {
        $this->client->disableReboot();
        [$admin, $bandSpace, $file, $storagePath] = $this->setupArchivedFile();
        $fileId = (string) $file->id;
        // The row only: the entity the request will read is still archived, as it is when both requests overlap.
        self::getContainer()->get(Connection::class)->executeStatement('UPDATE band_space_file SET archive_datetime = NULL WHERE id = ?', [$fileId]);

        $this->client->loginUser($admin);
        $this->client->request('DELETE', '/api/band_spaces/' . $bandSpace->id . '/files/' . $fileId . '/permanent', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => "Ce fichier n'est pas dans la corbeille",
            'status' => 409,
            'type' => '/errors/409',
            'description' => "Ce fichier n'est pas dans la corbeille",
        ]);
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $this->assertTrue($filesystem->fileExists('/band_space_files/' . $bandSpace->id . '/' . $storagePath));
        $activities = self::getContainer()->get(BandSpaceActivityRepository::class)->findForResource($bandSpace, BandSpaceModule::File, $fileId);
        $this->assertSame([], array_map(static fn (BandSpaceActivity $activity): string => $activity->type, $activities));
    }

    public function test_permanent_delete_is_forbidden_for_a_regular_member(): void
    {
        [, $bandSpace, $file] = $this->setupArchivedFile();
        $member = UserFactory::new()->create(['username' => 'member', 'email' => 'member@test.com']);
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member, 'role' => Role::User])->create();

        $this->client->loginUser($member);
        $this->client->request('DELETE', '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/permanent', [], [], self::HEADERS);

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

        $this->assertNotNull(self::getContainer()->get(BandSpaceFileRepository::class)
            ->findOneByIdAndBandSpace((string) $file->id, $bandSpace));
    }

    public function test_permanent_delete_refuses_a_file_that_is_not_in_the_trash(): void
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();
        $live = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $admin, 'originalName' => 'live.txt'])->create();

        $this->client->loginUser($admin);
        $this->client->request('DELETE', '/api/band_spaces/' . $bandSpace->id . '/files/' . $live->id . '/permanent', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertNotNull(self::getContainer()->get(BandSpaceFileRepository::class)
            ->findOneByIdAndBandSpace((string) $live->id, $bandSpace));
    }

    public function test_a_non_member_cannot_reach_the_trash(): void
    {
        [, $bandSpace, $file] = $this->setupArchivedFile();
        $outsider = UserFactory::new()->create(['username' => 'outsider', 'email' => 'outsider@test.com']);

        $this->client->loginUser($outsider);
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/restore', [], [], self::HEADERS);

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

    /**
     * The trash is frozen while the space itself is pending deletion (M-756): everything is about to go
     * anyway, and both processors go through the guarded checker variants.
     */
    public function test_the_trash_is_frozen_while_the_space_is_pending_deletion(): void
    {
        [$admin, $bandSpace, $file] = $this->setupArchivedFile();
        $bandSpace->deletionScheduledDatetime = new \DateTimeImmutable('+30 days');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($admin);
        $this->client->request('POST', '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/restore', [], [], self::HEADERS);

        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/409',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
            'status' => 409,
            'type' => '/errors/409',
            'description' => 'Cet espace est en attente de suppression, les modifications sont désactivées',
        ]);
    }

    /** @return string the id of the file, whose object the storage refused to delete */
    private function leaveChatMediaInStorage(string $discard, UnreliableStorageAdapter $storage, BandSpace $bandSpace, User $uploader): string
    {
        $temporaryFile = (string) tempnam(sys_get_temp_dir(), 'trash_test_');
        imagejpeg(imagecreatetruecolor(400, 300), $temporaryFile);
        $store = self::getContainer()->get(ChatMediaStore::class);
        $file = $store->storeImage(new UploadedFile($temporaryFile, 'kept.jpg', 'image/jpeg', null, true), $bandSpace, $uploader);
        if (is_file($temporaryFile)) {
            unlink($temporaryFile);
        }

        $storage->refusesDeletions = true;
        try {
            $store->{$discard}($file);
            $this->fail('The storage was expected to refuse');
        } catch (UnableToDeleteFile) {
        }

        return (string) $file->id;
    }

    /** @return string the id of the message that carries the file */
    private function sendInTheChat(BandSpaceFile $file): string
    {
        $message = MessageFactory::createOne([
            'thread' => MessageThreadFactory::createOne(['bandSpace' => $file->bandSpace]),
            'author' => $file->createdBy,
        ]);
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $file,
            'sourceType' => BandSpaceFileSourceTypes::CHAT_MESSAGE,
            'sourceId' => $message->id,
            'attachedBy' => $file->createdBy,
        ]);

        return (string) $message->id;
    }

    /**
     * @return array{0: object, 1: object, 2: BandSpaceFile, 3: string} admin, bandSpace, file, storagePath
     */
    private function setupArchivedFile(?\DateTimeImmutable $archivedAt = null, int $sizeBytes = 19): array
    {
        $admin = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $admin, 'role' => Role::Admin])->create();

        $file = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $admin,
            'originalName' => 'archived.txt',
            'archiveDatetime' => $archivedAt ?? new \DateTimeImmutable('-2 days'),
        ])->create();

        $storagePath = 'trash-' . bin2hex(random_bytes(4)) . '.txt';
        $version = BandSpaceFileVersionFactory::new([
            'bandSpaceFile' => $file,
            'versionNumber' => 1,
            'createdBy' => $admin,
            'mimeType' => 'text/plain',
            'size' => $sizeBytes,
            'storagePath' => $storagePath,
        ])->create();

        $file->currentVersion = $version;
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        /** @var FilesystemOperator $fs */
        $fs = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $fs->write('/band_space_files/' . $bandSpace->id . '/' . $storagePath, self::CONTENT);

        return [$admin, $bandSpace, $file, $storagePath];
    }
}
