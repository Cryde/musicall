<?php declare(strict_types=1);

namespace App\Tests\Api\BandSpace\File;

use App\Tests\ApiTestAssertionsTrait;
use App\Tests\ApiTestCase;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileAttachmentFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFileFactory;
use App\Tests\Factory\BandSpace\File\BandSpaceFolderFactory;
use App\Tests\Factory\User\UserFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class BandSpaceFolderCollectionTest extends ApiTestCase
{
    use ApiTestAssertionsTrait;

    public function test_list_returns_empty_tree(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $bandSpaceId = $bandSpace->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpaceId . '/folders',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFolder',
            '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders',
            '@type' => 'Collection',
            'totalItems' => 0,
            'member' => [],
            'virtualFolders' => [
                ['id' => 'virtual:task', 'name' => 'Tâches', 'source' => 'task', 'file_count' => 0],
                ['id' => 'virtual:finance', 'name' => 'Finances', 'source' => 'finance', 'file_count' => 0],
                ['id' => 'virtual:note', 'name' => 'Notes', 'source' => 'note', 'file_count' => 0],
                ['id' => 'virtual:song', 'name' => 'Titres', 'source' => 'song', 'file_count' => 0],
                ['id' => 'virtual:setlist', 'name' => 'Setlists', 'source' => 'setlist', 'file_count' => 0],
                ['id' => 'virtual:message', 'name' => 'Chat', 'source' => 'message', 'file_count' => 0],
            ],
        ]);
    }

    public function test_list_names_the_virtual_folders_in_english(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $bandSpaceId = $bandSpace->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpaceId . '/folders',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_LOCALE' => 'en'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFolder',
            '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders',
            '@type' => 'Collection',
            'totalItems' => 0,
            'member' => [],
            'virtualFolders' => [
                ['id' => 'virtual:task', 'name' => 'Tasks', 'source' => 'task', 'file_count' => 0],
                ['id' => 'virtual:finance', 'name' => 'Finances', 'source' => 'finance', 'file_count' => 0],
                ['id' => 'virtual:note', 'name' => 'Notes', 'source' => 'note', 'file_count' => 0],
                ['id' => 'virtual:song', 'name' => 'Songs', 'source' => 'song', 'file_count' => 0],
                ['id' => 'virtual:setlist', 'name' => 'Setlists', 'source' => 'setlist', 'file_count' => 0],
                ['id' => 'virtual:message', 'name' => 'Chat', 'source' => 'message', 'file_count' => 0],
            ],
        ]);
    }

    public function test_list_returns_nested_tree(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $live = BandSpaceFolderFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'name' => 'Live',
            'creationDatetime' => new \DateTimeImmutable('2026-04-01 10:00:00'),
        ])->create();
        $live2026 = BandSpaceFolderFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'name' => '2026',
            'parent' => $live,
            'creationDatetime' => new \DateTimeImmutable('2026-04-02 10:00:00'),
        ])->create();
        $paris = BandSpaceFolderFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'name' => 'paris',
            'parent' => $live2026,
            'creationDatetime' => new \DateTimeImmutable('2026-04-03 10:00:00'),
        ])->create();
        $riders = BandSpaceFolderFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'name' => 'Riders',
            'creationDatetime' => new \DateTimeImmutable('2026-04-04 10:00:00'),
        ])->create();

        $bandSpaceId = $bandSpace->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpaceId . '/folders',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFolder',
            '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders',
            '@type' => 'Collection',
            'totalItems' => 2,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders/' . $live->id,
                    '@type' => 'BandSpaceFolder',
                    'id' => $live->id,
                    'band_space_id' => $bandSpaceId,
                    'name' => 'Live',
                    'parent_id' => null,
                    'depth' => 0,
                    'file_count' => 0,
                    'children' => [
                        [
                            'id' => $live2026->id,
                            'band_space_id' => $bandSpaceId,
                            'name' => '2026',
                            'parent_id' => $live->id,
                            'depth' => 1,
                            'file_count' => 0,
                            'children' => [
                                [
                                    'id' => $paris->id,
                                    'band_space_id' => $bandSpaceId,
                                    'name' => 'paris',
                                    'parent_id' => $live2026->id,
                                    'depth' => 2,
                                    'file_count' => 0,
                                    'children' => [],
                                    'creation_datetime' => '2026-04-03T10:00:00+00:00',
                                    'update_datetime' => null,
                                ],
                            ],
                            'creation_datetime' => '2026-04-02T10:00:00+00:00',
                            'update_datetime' => null,
                        ],
                    ],
                    'creation_datetime' => '2026-04-01T10:00:00+00:00',
                    'update_datetime' => null,
                ],
                [
                    '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders/' . $riders->id,
                    '@type' => 'BandSpaceFolder',
                    'id' => $riders->id,
                    'band_space_id' => $bandSpaceId,
                    'name' => 'Riders',
                    'parent_id' => null,
                    'depth' => 0,
                    'file_count' => 0,
                    'children' => [],
                    'creation_datetime' => '2026-04-04T10:00:00+00:00',
                    'update_datetime' => null,
                ],
            ],
            'virtualFolders' => [
                ['id' => 'virtual:task', 'name' => 'Tâches', 'source' => 'task', 'file_count' => 0],
                ['id' => 'virtual:finance', 'name' => 'Finances', 'source' => 'finance', 'file_count' => 0],
                ['id' => 'virtual:note', 'name' => 'Notes', 'source' => 'note', 'file_count' => 0],
                ['id' => 'virtual:song', 'name' => 'Titres', 'source' => 'song', 'file_count' => 0],
                ['id' => 'virtual:setlist', 'name' => 'Setlists', 'source' => 'setlist', 'file_count' => 0],
                ['id' => 'virtual:message', 'name' => 'Chat', 'source' => 'message', 'file_count' => 0],
            ],
        ]);
    }

    public function test_list_virtual_folders_count_active_attached_files(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $task1 = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $task1, 'sourceType' => 'task', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        $task2 = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $task2, 'sourceType' => 'task', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        $finance1 = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $finance1, 'sourceType' => 'finance', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        $song1 = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $song1, 'sourceType' => 'song', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        $setlist1 = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $setlist1, 'sourceType' => 'setlist', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        $setlist2 = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $setlist2, 'sourceType' => 'setlist', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        // Archived attached file — must not count
        $archived = BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'archiveDatetime' => new \DateTimeImmutable(),
        ])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $archived, 'sourceType' => 'task', 'sourceId' => Uuid::v7()->toRfc4122(), 'attachedBy' => $user,
        ]);
        // Manual file — must not appear in any virtual folder
        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $bandSpaceId = $bandSpace->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpaceId . '/folders',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFolder',
            '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders',
            '@type' => 'Collection',
            'totalItems' => 0,
            'member' => [],
            'virtualFolders' => [
                ['id' => 'virtual:task', 'name' => 'Tâches', 'source' => 'task', 'file_count' => 2],
                ['id' => 'virtual:finance', 'name' => 'Finances', 'source' => 'finance', 'file_count' => 1],
                ['id' => 'virtual:note', 'name' => 'Notes', 'source' => 'note', 'file_count' => 0],
                ['id' => 'virtual:song', 'name' => 'Titres', 'source' => 'song', 'file_count' => 1],
                ['id' => 'virtual:setlist', 'name' => 'Setlists', 'source' => 'setlist', 'file_count' => 2],
                ['id' => 'virtual:message', 'name' => 'Chat', 'source' => 'message', 'file_count' => 0],
            ],
        ]);
    }

    /**
     * The count on a folder row is what opening that folder lists: its own live files, whether or not
     * they are attached to something, and nothing from its subfolders. A recursive count would promise
     * rows the folder does not have.
     */
    public function test_list_counts_the_live_files_directly_in_each_folder(): void
    {
        $user = UserFactory::new()->asBaseUser()->create();
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $user])->create();

        $live = BandSpaceFolderFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'name' => 'Live',
            'creationDatetime' => new \DateTimeImmutable('2026-04-01 10:00:00'),
        ])->create();
        $live2026 = BandSpaceFolderFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'name' => '2026',
            'parent' => $live,
            'creationDatetime' => new \DateTimeImmutable('2026-04-02 10:00:00'),
        ])->create();

        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'folder' => $live])->create();
        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'folder' => $live])->create();

        // Attached to a note and filed in Live: the folder lists it, so the folder counts it.
        $attached = BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'folder' => $live])->create();
        BandSpaceFileAttachmentFactory::createOne([
            'bandSpaceFile' => $attached,
            'sourceType' => 'note',
            'sourceId' => Uuid::v7()->toRfc4122(),
            'attachedBy' => $user,
        ]);

        // In the trash, so Live does not list it and must not count it.
        BandSpaceFileFactory::new([
            'bandSpace' => $bandSpace,
            'createdBy' => $user,
            'folder' => $live,
            'archiveDatetime' => new \DateTimeImmutable(),
        ])->create();

        // In the subfolder, counted there and not rolled up into Live.
        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user, 'folder' => $live2026])->create();

        // At the root, so it belongs to no folder row at all.
        BandSpaceFileFactory::new(['bandSpace' => $bandSpace, 'createdBy' => $user])->create();

        $bandSpaceId = $bandSpace->id;

        $this->client->loginUser($user);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpaceId . '/folders',
            [],
            ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'],
        );

        $this->assertResponseIsSuccessful();
        $this->assertJsonEquals([
            '@context' => '/api/contexts/BandSpaceFolder',
            '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders',
            '@type' => 'Collection',
            'totalItems' => 1,
            'member' => [
                [
                    '@id' => '/api/band_spaces/' . $bandSpaceId . '/folders/' . $live->id,
                    '@type' => 'BandSpaceFolder',
                    'id' => $live->id,
                    'band_space_id' => $bandSpaceId,
                    'name' => 'Live',
                    'parent_id' => null,
                    'depth' => 0,
                    'file_count' => 3,
                    'children' => [
                        [
                            'id' => $live2026->id,
                            'band_space_id' => $bandSpaceId,
                            'name' => '2026',
                            'parent_id' => $live->id,
                            'depth' => 1,
                            'file_count' => 1,
                            'children' => [],
                            'creation_datetime' => '2026-04-02T10:00:00+00:00',
                            'update_datetime' => null,
                        ],
                    ],
                    'creation_datetime' => '2026-04-01T10:00:00+00:00',
                    'update_datetime' => null,
                ],
            ],
            'virtualFolders' => [
                ['id' => 'virtual:task', 'name' => 'Tâches', 'source' => 'task', 'file_count' => 0],
                ['id' => 'virtual:finance', 'name' => 'Finances', 'source' => 'finance', 'file_count' => 0],
                ['id' => 'virtual:note', 'name' => 'Notes', 'source' => 'note', 'file_count' => 1],
                ['id' => 'virtual:song', 'name' => 'Titres', 'source' => 'song', 'file_count' => 0],
                ['id' => 'virtual:setlist', 'name' => 'Setlists', 'source' => 'setlist', 'file_count' => 0],
                ['id' => 'virtual:message', 'name' => 'Chat', 'source' => 'message', 'file_count' => 0],
            ],
        ]);
    }

    public function test_list_not_member_returns_403(): void
    {
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'member', 'email' => 'member@test.com']);
        $other = UserFactory::new()->asBaseUser()->create(['username' => 'other', 'email' => 'other@test.com']);
        $bandSpace = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $bandSpace, 'user' => $member])->create();

        $this->client->loginUser($other);
        $this->client->jsonRequest(
            'GET',
            '/api/band_spaces/' . $bandSpace->id . '/folders',
            [],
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
}
