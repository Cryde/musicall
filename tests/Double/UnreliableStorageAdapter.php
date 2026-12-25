<?php

declare(strict_types=1);

namespace App\Tests\Double;

use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToWriteFile;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** The suite's in-memory storage, which a test can make refuse writes or deletions, as a bucket that is down does. */
final class UnreliableStorageAdapter extends InMemoryFilesystemAdapter
{
    public bool $refusesWrites = false;

    public bool $refusesDeletions = false;

    /** The only file it refuses to delete, for a deletion that stops half way. Without a leading slash. */
    public ?string $undeletablePath = null;

    /** To call before anything reads or stores a file: a container never replaces a service it has built. */
    public static function installIn(ContainerInterface $container): self
    {
        $adapter = new self();
        $container->set('oneup_flysystem.musicall_filesystem', new Filesystem($adapter));

        return $adapter;
    }

    public function write(string $path, string $contents, Config $config): void
    {
        if ($this->refusesWrites) {
            throw UnableToWriteFile::atLocation($path, 'the storage refuses');
        }

        parent::write($path, $contents, $config);
    }

    public function delete(string $path): void
    {
        if ($this->refusesDeletions || $path === $this->undeletablePath) {
            throw UnableToDeleteFile::atLocation($path, 'the storage refuses');
        }

        parent::delete($path);
    }
}
