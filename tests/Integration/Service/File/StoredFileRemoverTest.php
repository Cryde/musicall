<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\File;

use App\Entity\Image\UserProfilePicture;
use App\Entity\Service\Service;
use App\Entity\Service\ServiceAudio;
use App\Entity\Service\ServiceMedia;
use App\Entity\Service\ServiceWork;
use App\Entity\Service\ServiceWorkImage;
use App\Service\BandSpace\Chat\ChatImagePreviewStreamer;
use App\Service\File\StoredFileRemover;
use App\Tests\Double\RecordedLogs;
use App\Tests\Double\UnreliableStorageAdapter;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToDeleteFile;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Liip\ImagineBundle\Model\Binary;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vich\UploaderBundle\Mapping\PropertyMappingFactoryInterface;
use Vich\UploaderBundle\Storage\StorageInterface;

/** A stored file goes with the copies LiipImagine resized from it (#1576). */
class StoredFileRemoverTest extends KernelTestCase
{
    private const string PICTURE_PATH = '/images/user/profile/stored-file-remover-picture.jpg';
    private const string OTHER_PICTURE_PATH = '/images/user/profile/stored-file-remover-other.jpg';
    private const array FILTERS = ['user_profile_picture_small', 'user_profile_picture_large'];

    private UnreliableStorageAdapter $storage;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();
        $this->storage = UnreliableStorageAdapter::installIn(self::getContainer());
    }

    protected function tearDown(): void
    {
        // The resized copies are real files, under public/media/cache.
        $this->cacheManager()->remove([self::PICTURE_PATH, self::OTHER_PICTURE_PATH]);
        parent::tearDown();
    }

    public function test_the_resized_copies_go_with_the_picture_they_were_made_from(): void
    {
        $this->storeWithResizedCopies(self::PICTURE_PATH);
        $this->storeWithResizedCopies(self::OTHER_PICTURE_PATH);

        $this->remover()->removeOrLog([self::PICTURE_PATH]);

        $this->assertFalse($this->storage->fileExists(self::PICTURE_PATH));
        $this->assertSame([], $this->resizedCopiesOf(self::PICTURE_PATH));
        $this->assertTrue($this->storage->fileExists(self::OTHER_PICTURE_PATH));
        $this->assertSame(self::FILTERS, $this->resizedCopiesOf(self::OTHER_PICTURE_PATH));
    }

    public function test_a_row_that_goes_after_its_file_hears_of_a_refusal(): void
    {
        $this->storeWithResizedCopies(self::PICTURE_PATH);
        $this->storage->refusesDeletions = true;

        try {
            $this->remover()->removeFilesOf($this->picture());
            $this->fail('The refusal was expected to be thrown');
        } catch (UnableToDeleteFile) {
        }

        $this->assertTrue($this->storage->fileExists(self::PICTURE_PATH));
        $this->assertSame(self::FILTERS, $this->resizedCopiesOf(self::PICTURE_PATH));
    }

    /** Their rows are already gone, so one refusal must not keep the others. */
    public function test_a_file_the_storage_refuses_to_delete_is_logged_and_the_others_still_go(): void
    {
        $records = RecordedLogs::installIn(self::getContainer());
        $this->filesystem()->write(self::PICTURE_PATH, 'stored');
        $this->filesystem()->write(self::OTHER_PICTURE_PATH, 'stored');
        $this->storage->undeletablePath = ltrim(self::PICTURE_PATH, '/');

        $this->remover()->removeOrLog([self::PICTURE_PATH, self::OTHER_PICTURE_PATH]);

        $this->assertTrue($this->storage->fileExists(self::PICTURE_PATH));
        $this->assertFalse($this->storage->fileExists(self::OTHER_PICTURE_PATH));
        $this->assertCount(1, $records->getRecords());
        $this->assertSame('Could not delete a stored file', $records->getRecords()[0]->message);
        $this->assertSame(self::PICTURE_PATH, $records->getRecords()[0]->context['path']);
        $this->assertInstanceOf(UnableToDeleteFile::class, $records->getRecords()[0]->context['exception']);
    }

    public function test_a_service_lists_every_file_it_holds(): void
    {
        $service = new Service();
        $service->id = 'service-id';
        $audio = new ServiceAudio();
        $audio->service = $service;
        $audio->storagePath = 'after.m4a';
        $service->audio->add($audio);
        $media = new ServiceMedia();
        $media->thumbnailImageName = 'thumbnail.jpg';
        $service->media->add($media);
        $service->media->add(new ServiceMedia());
        foreach (['first.webp', 'second.webp'] as $imageName) {
            $work = new ServiceWork();
            $work->service = $service;
            $image = new ServiceWorkImage();
            $image->work = $work;
            $image->storagePath = $imageName;
            $work->images->add($image);
            $service->works->add($work);
        }

        $this->assertSame([
            'service_audio/service-id/after.m4a',
            'images/musician/media/thumbnail.jpg',
            'service_work_images/service-id/first.webp',
            'service_work_images/service-id/second.webp',
        ], array_map(static fn (string $path): string => ltrim($path, '/'), $this->remover()->pathsOf(...$service->rowsWithFiles())));
    }

    /** VichUploader's own removals are on by default, for a mapping added later too, and delete before the commit. */
    public function test_no_mapping_lets_vich_uploader_delete_a_file(): void
    {
        /** @var array<string, array{delete_on_remove: bool, delete_on_update: bool}> $mappings */
        $mappings = self::getContainer()->getParameter('vich_uploader.mappings');

        $this->assertNotSame([], $mappings);
        $this->assertSame([], array_keys(array_filter($mappings, static fn (array $mapping): bool => $mapping['delete_on_remove'] || $mapping['delete_on_update'])));
    }

    public function test_a_copy_that_cannot_be_deleted_is_logged_and_the_picture_still_goes(): void
    {
        $this->storeWithResizedCopies(self::PICTURE_PATH);
        $cacheManager = $this->createStub(CacheManager::class);
        $cacheManager->method('remove')->willThrowException(new \RuntimeException('read-only disk'));
        $records = new TestHandler();
        $remover = new StoredFileRemover(
            self::getContainer()->get(StorageInterface::class),
            self::getContainer()->get(PropertyMappingFactoryInterface::class),
            $this->filesystem(),
            $cacheManager,
            self::getContainer()->get(ChatImagePreviewStreamer::class),
            new Logger('test', [$records]),
        );

        $remover->removeFilesOf($this->picture());

        $this->assertFalse($this->storage->fileExists(self::PICTURE_PATH));
        $this->assertSame(
            [['Could not delete the resized copies of a stored file', self::PICTURE_PATH]],
            array_map(static fn ($record): array => [$record->message, $record->context['path']], $records->getRecords()),
        );
    }

    private function picture(): UserProfilePicture
    {
        $picture = new UserProfilePicture();
        $picture->imageName = basename(self::PICTURE_PATH);

        return $picture;
    }

    private function storeWithResizedCopies(string $path): void
    {
        $this->filesystem()->write($path, 'stored');
        foreach (self::FILTERS as $filter) {
            $this->cacheManager()->store(new Binary('resized', 'image/jpeg', 'jpeg'), $path, $filter);
        }
    }

    /** @return list<string> the filters the picture still has a copy for */
    private function resizedCopiesOf(string $path): array
    {
        return array_values(array_filter(self::FILTERS, fn (string $filter): bool => $this->cacheManager()->isStored($path, $filter)));
    }

    private function remover(): StoredFileRemover
    {
        return self::getContainer()->get(StoredFileRemover::class);
    }

    private function cacheManager(): CacheManager
    {
        return self::getContainer()->get(CacheManager::class);
    }

    private function filesystem(): FilesystemOperator
    {
        /** @var FilesystemOperator $filesystem */
        $filesystem = self::getContainer()->get('oneup_flysystem.musicall_filesystem');

        return $filesystem;
    }
}
