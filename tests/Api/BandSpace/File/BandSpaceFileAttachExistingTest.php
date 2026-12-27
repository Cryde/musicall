<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Enum\BandSpace\BandSpaceModule;
use App\Enum\BandSpace\FinanceEntryScope;
use App\Enum\BandSpace\TaskStatus;
use App\Repository\BandSpace\BandSpaceActivityRepository;
use App\Repository\BandSpace\BandSpaceFileAttachmentRepository;
use App\Repository\BandSpace\BandSpaceFileRepository;
use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileAttachmentFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\SongFileFolderFactory;
use App\Tests\Factory\BandSpace\FinanceCategoryFactory;
use App\Tests\Factory\BandSpace\FinanceEntryFactory;
use App\Tests\Factory\BandSpace\SetlistFactory;
use App\Tests\Factory\BandSpace\SongFactory;
use App\Tests\Factory\BandSpace\TaskFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceFileAttachExistingTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_attach_existing_to_task(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'task', 'sourceId' => $task->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();

        $attachmentRepo = self::getContainer()->get(BandSpaceFileAttachmentRepository::class);
        $fileRepo = self::getContainer()->get(BandSpaceFileRepository::class);
        $reloaded = $fileRepo->find($file->id);
        $this->assertNotNull($reloaded);
        $attachment = $attachmentRepo->findOneByFileAndSource($reloaded, 'task', $task->id);
        $this->assertNotNull($attachment);
    }

    public function test_attach_existing_with_an_upper_case_task_id(): void
    {
        // Stored lower case, or the file card would not find the task title it is keyed by.
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'title' => 'Réparer l\'ampli'])->create();
        $file = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'originalName' => 'schema-ampli.pdf',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'task', 'sourceId' => strtoupper((string) $task->id)],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $reloaded = self::getContainer()->get(BandSpaceFileRepository::class)->find($file->id);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFile',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id,
            '@type' => 'BandSpaceFile',
            'id' => $file->id,
            'band_space_id' => $bandSpace->id,
            'original_name' => 'schema-ampli.pdf',
            'folder_path' => [],
            'tags' => [],
            'attachments' => [
                ['source_type' => 'task', 'source_id' => $task->id, 'source_label' => 'Réparer l\'ampli'],
            ],
            'version_count' => 0,
            'created_by' => [
                'id' => $user->id,
                'username' => 'batteur',
                'display_name' => 'batteur',
                'profile_picture_url' => null,
            ],
            'download_url' => '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
            'creation_datetime' => '2026-09-01T10:00:00+00:00',
            'update_datetime' => $reloaded?->updateDatetime?->format('c'),
        ]);
    }

    public function test_attach_existing_already_attached_returns_422(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $task = TaskFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $file,
            'sourceType' => 'task',
            'sourceId' => (string) $task->id,
            'attachedBy' => $user,
        ]);

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'task', 'sourceId' => $task->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function test_attach_existing_to_song(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $song = SongFactory::new(['bandSpace' => $bandSpace, 'title' => 'Song X'])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'song', 'sourceId' => (string) $song->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();

        $attachmentRepo = self::getContainer()->get(BandSpaceFileAttachmentRepository::class);
        $this->assertNotNull($attachmentRepo->findOneByFileAndSource($file, 'song', (string) $song->id));
    }

    public function test_attach_existing_into_a_folder_of_the_song(): void
    {
        $user = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $song = SongFactory::new(['bandSpace' => $bandSpace, 'title' => 'New 45'])->create();
        $stems = SongFileFolderFactory::createOne(['song' => $song, 'createdBy' => $user, 'name' => 'Stems']);
        $file = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'originalName' => 'kick.wav',
            'creationDatetime' => new \DateTimeImmutable('2026-09-01 10:00:00'),
        ])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'song', 'sourceId' => (string) $song->id, 'songFolderId' => $stems->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $reloaded = self::getContainer()->get(BandSpaceFileRepository::class)->find($file->id);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFile',
            '@id' => '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id,
            '@type' => 'BandSpaceFile',
            'id' => $file->id,
            'band_space_id' => $bandSpace->id,
            'original_name' => 'kick.wav',
            'folder_path' => [],
            'tags' => [],
            'attachments' => [
                ['source_type' => 'song', 'source_id' => $song->id, 'source_label' => 'New 45', 'song_folder_id' => $stems->id],
            ],
            'version_count' => 0,
            'created_by' => [
                'id' => $user->id,
                'username' => 'batteur',
                'display_name' => 'batteur',
                'profile_picture_url' => null,
            ],
            'download_url' => '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/download',
            'creation_datetime' => '2026-09-01T10:00:00+00:00',
            'update_datetime' => $reloaded?->updateDatetime?->format('c'),
        ]);
    }

    public function test_attach_existing_into_a_folder_of_another_song_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $song = SongFactory::new(['bandSpace' => $bandSpace])->create();
        $elsewhere = SongFileFolderFactory::createOne(['song' => SongFactory::new(['bandSpace' => $bandSpace]), 'createdBy' => $user]);
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'song', 'sourceId' => (string) $song->id, 'songFolderId' => $elsewhere->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/400',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Ce dossier n\'appartient pas à ce titre',
            'status' => 400,
            'type' => '/errors/400',
            'description' => 'Ce dossier n\'appartient pas à ce titre',
        ]);
        $this->assertNull(self::getContainer()->get(BandSpaceFileAttachmentRepository::class)->findOneByFileAndSource($file, 'song', (string) $song->id));
    }

    public function test_attach_existing_song_in_other_band_returns_404(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $otherBand = BandSpaceFactory::new()->create();
        $songInOther = SongFactory::new(['bandSpace' => $otherBand, 'title' => 'Foreign'])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'song', 'sourceId' => (string) $songInOther->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Titre introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Titre introuvable',
        ]);
    }

    public function test_attach_existing_to_setlist(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $setlist = SetlistFactory::new(['bandSpace' => $bandSpace, 'name' => 'Live 2026'])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'setlist', 'sourceId' => (string) $setlist->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();

        $attachmentRepo = self::getContainer()->get(BandSpaceFileAttachmentRepository::class);
        $this->assertNotNull($attachmentRepo->findOneByFileAndSource($file, 'setlist', (string) $setlist->id));
    }

    public function test_attach_existing_setlist_in_other_band_returns_404(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();
        $otherBand = BandSpaceFactory::new()->create();
        $setlistInOther = SetlistFactory::new(['bandSpace' => $otherBand, 'name' => 'Foreign'])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'setlist', 'sourceId' => (string) $setlistInOther->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/404',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Setlist introuvable',
            'status' => 404,
            'type' => '/errors/404',
            'description' => 'Setlist introuvable',
        ]);
    }

    public function test_attach_existing_personal_finance_by_non_owner_returns_403(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create();
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        $ownerMembership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner])->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $other])->create();

        $category = FinanceCategoryFactory::new(['bandSpace' => $bandSpace])->create();
        $entry = FinanceEntryFactory::new([
            'category' => $category,
            'scope' => FinanceEntryScope::Personal,
            'member' => $ownerMembership,
        ])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $other])->create();

        $this->client->loginUser($other);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'finance', 'sourceId' => $entry->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /** The file is the band's, the personal entry's label is not (#1146). */
    public function test_attach_existing_to_a_personal_finance_entry_does_not_name_it_in_the_file_feed(): void
    {
        $owner = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        $ownerMembership = BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $owner])->create();

        $category = FinanceCategoryFactory::new(['bandSpace' => $bandSpace])->create();
        $entry = FinanceEntryFactory::new([
            'category' => $category,
            'label' => 'Cours de chant',
            'scope' => FinanceEntryScope::Personal,
            'member' => $ownerMembership,
        ])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $owner])->create();
        $bandSpaceId = (string) $bandSpace->id;
        $entryId = (string) $entry->id;

        $this->client->loginUser($owner);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpaceId . '/files/' . $file->id . '/attach',
            ['sourceType' => 'finance', 'sourceId' => $entryId],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $payloads = array_map(
            static fn ($activity): ?array => $activity->payload,
            self::getContainer()->get(BandSpaceActivityRepository::class)->findBy([
                'bandSpace' => $bandSpaceId,
                'module' => BandSpaceModule::File,
                'type' => 'attached',
            ]),
        );
        $this->assertSame([['source_type' => 'finance', 'source_id' => $entryId, 'source_label' => null]], $payloads);
    }

    /**
     * Same rule as the archived song and the archived setlist, one module over: a task the band has
     * closed takes no new document, while detaching one already attached stays possible.
     */
    public function test_attach_existing_to_an_archived_task_is_refused(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $task = TaskFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'status' => TaskStatus::Done,
            'archiveDatetime' => new \DateTimeImmutable('2026-04-01 10:00:00'),
        ])->create();
        $file = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'POST',
            '/api/band_spaces/' . $bandSpace->id . '/files/' . $file->id . '/attach',
            ['sourceType' => 'task', 'sourceId' => $task->id],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonEquals([
            '@context' => '/api/contexts/Error',
            '@id' => '/api/errors/422',
            '@type' => 'Error',
            'title' => 'An error occurred',
            'detail' => 'Une tâche archivée est en lecture seule, désarchive-la pour la modifier',
            'status' => 422,
            'type' => '/errors/422',
            'description' => 'Une tâche archivée est en lecture seule, désarchive-la pour la modifier',
        ]);

        $fileRepo = self::getContainer()->get(BandSpaceFileRepository::class);
        $attachmentRepo = self::getContainer()->get(BandSpaceFileAttachmentRepository::class);
        $this->assertNull($attachmentRepo->findOneByFileAndSource($fileRepo->find($file->id), 'task', $task->id));
    }
}
