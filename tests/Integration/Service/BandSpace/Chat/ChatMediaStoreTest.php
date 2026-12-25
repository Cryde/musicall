<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\BandSpace\Chat;

use App\Service\BandSpace\Chat\ChatMediaStore;
use App\Service\Procedure\Message\MessageSenderProcedure;
use App\Tests\Double\UnreliableStorageAdapter;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\BandSpace\BandSpaceMembershipFactory;
use App\Tests\Factory\Message\MessageThreadFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToDeleteFile;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * The media of a band chat message that could not be sent (#1255): the send fails inside its
 * transaction, which closes the entity manager, and the media stored before it must still go.
 */
#[ResetDatabase]
class ChatMediaStoreTest extends KernelTestCase
{
    private ?string $temporaryFile = null;

    protected function tearDown(): void
    {
        if ($this->temporaryFile !== null && is_file($this->temporaryFile)) {
            unlink($this->temporaryFile);
        }

        parent::tearDown();
    }

    public function test_media_of_a_failed_send_is_discarded_once_the_entity_manager_is_closed(): void
    {
        self::bootKernel();
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        BandSpaceMembershipFactory::new(['bandSpace' => $space, 'user' => $member])->create();
        $channel = MessageThreadFactory::new()->forBandSpace($space)->create();

        $store = self::getContainer()->get(ChatMediaStore::class);
        $file = $store->storeImage($this->jpegUpload(), $space, $member);
        $fileId = (string) $file->id;
        $path = '/band_space_files/' . $space->id . '/' . $file->currentVersion?->storagePath;
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');
        $this->assertTrue($filesystem->fileExists($path));

        try {
            self::getContainer()->get(MessageSenderProcedure::class)->processByThread(
                $channel,
                $member,
                '',
                static function (): void {
                    throw new \RuntimeException('the send fails');
                },
            );
            $this->fail('The send was expected to fail');
        } catch (\RuntimeException) {
        }
        $this->assertFalse(self::getContainer()->get(EntityManagerInterface::class)->isOpen());

        $store->discardUnsent($file);

        $this->assertFalse($filesystem->fileExists($path));
        $connection = self::getContainer()->get(Connection::class);
        $this->assertFalse($connection->fetchOne('SELECT 1 FROM band_space_file WHERE id = ?', [$fileId]));
        $this->assertFalse($connection->fetchOne('SELECT 1 FROM band_space_file_version WHERE band_space_file_id = ?', [$fileId]));
    }

    #[TestWith(['discard'], 'the media of a deleted message')]
    #[TestWith(['discardUnsent'], 'the media of a message that could not be sent')]
    public function test_media_the_storage_refuses_to_delete_goes_with_the_next_purge(string $discard): void
    {
        self::bootKernel();
        $storage = UnreliableStorageAdapter::installIn(self::getContainer());
        $member = UserFactory::new()->asBaseUser()->create(['username' => 'batteur', 'email' => 'batteur@test.com']);
        $space = BandSpaceFactory::new()->create();
        $store = self::getContainer()->get(ChatMediaStore::class);
        $file = $store->storeImage($this->jpegUpload(), $space, $member);
        $fileId = (string) $file->id;
        $storagePath = $file->currentVersion?->storagePath;
        $path = '/band_space_files/' . $space->id . '/' . $storagePath;
        $storage->refusesDeletions = true;

        try {
            $store->{$discard}($file);
            $this->fail('The refusal was expected to be thrown');
        } catch (UnableToDeleteFile) {
        }

        $this->assertTrue($storage->fileExists($path));
        $connection = self::getContainer()->get(Connection::class);
        $this->assertSame([$storagePath], $connection->fetchFirstColumn('SELECT storage_path FROM band_space_file_version WHERE band_space_file_id = ?', [$fileId]));

        // The purge runs in a process of its own, with nothing loaded yet.
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $storage->refusesDeletions = false;
        $purge = new CommandTester((new Application(self::$kernel))->find('app:band-space:purge'));
        $purge->execute([]);

        $purge->assertCommandIsSuccessful();
        $this->assertFalse($storage->fileExists($path));
        $this->assertFalse($connection->fetchOne('SELECT 1 FROM band_space_file WHERE id = ?', [$fileId]));
        $this->assertFalse($connection->fetchOne('SELECT 1 FROM band_space_file_version WHERE band_space_file_id = ?', [$fileId]));
    }

    private function jpegUpload(): UploadedFile
    {
        $this->temporaryFile = (string) tempnam(sys_get_temp_dir(), 'chat_media_store_test_');
        imagejpeg(imagecreatetruecolor(400, 300), $this->temporaryFile);

        return new UploadedFile($this->temporaryFile, 'photo.jpg', 'image/jpeg', null, true);
    }
}
