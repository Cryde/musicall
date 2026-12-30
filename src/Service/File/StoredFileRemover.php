<?php

declare(strict_types=1);

namespace App\Service\File;

use App\Service\BandSpace\Chat\ChatImagePreviewStreamer;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Liip\ImagineBundle\Imagine\Cache\CacheManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Vich\UploaderBundle\Mapping\PropertyMappingFactoryInterface;
use Vich\UploaderBundle\Storage\StorageInterface;

/**
 * Deletes a stored file, and with it the copies resized from it, by LiipImagine or for a chat bubble. Nothing does it
 * on its own when a row is removed: whoever removes the row calls this.
 */
readonly class StoredFileRemover
{
    public function __construct(
        private StorageInterface $vichStorage,
        private PropertyMappingFactoryInterface $mappingFactory,
        #[Target('musicallFilesystem')]
        private FilesystemOperator $musicallFilesystem,
        private CacheManager $cacheManager,
        private ChatImagePreviewStreamer $chatImagePreviewStreamer,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Where the files of these rows are stored. To ask before the rows are removed: some folders are named by a parent's
     * id, which is lost with it.
     *
     * @return list<string>
     */
    public function pathsOf(object ...$rows): array
    {
        $paths = [];
        foreach ($rows as $row) {
            foreach ($this->mappingFactory->fromObject($row) as $mapping) {
                $paths[] = $this->vichStorage->resolvePath($row, $mapping->getFilePropertyName(), relative: true);
            }
        }

        return array_values(array_unique(array_filter($paths, static fn (?string $path): bool => $path !== null)));
    }

    /**
     * For a row that goes after its file: a storage that refuses throws, so the row stays and a later run tries again.
     *
     * @throws FilesystemException
     */
    public function removeFilesOf(object $row): void
    {
        foreach ($this->pathsOf($row) as $path) {
            $this->remove($path);
        }
    }

    /**
     * For files no row names any more, so once the removal of their rows is committed. Nothing would try again: a refusal
     * is logged.
     *
     * @param list<string> $paths
     */
    public function removeOrLog(array $paths): void
    {
        foreach ($paths as $path) {
            try {
                $this->remove($path);
            } catch (\Throwable $exception) {
                $this->logger->error('Could not delete a stored file', ['path' => $path, 'exception' => $exception]);
            }
        }
    }

    /** @throws FilesystemException */
    private function remove(string $path): void
    {
        $this->musicallFilesystem->delete($path);

        try {
            $this->chatImagePreviewStreamer->forget($path);
            $this->cacheManager->remove($path);
        } catch (\Throwable $exception) {
            // The file itself is gone: a copy left on the local disk is no reason to keep its row.
            $this->logger->error('Could not delete the resized copies of a stored file', ['path' => $path, 'exception' => $exception]);
        }
    }
}
