<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\File;

use App\Service\File\RemoteFileDownloader;
use App\Tests\Double\UnreliableStorageAdapter;
use League\Flysystem\Filesystem as Storage;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToWriteFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;

class RemoteFileDownloaderTest extends TestCase
{
    /** One transparent pixel. */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    #[DataProvider('unsafeUrlProvider')]
    public function test_download_rejects_unsafe_url(string $url): void
    {
        $musicallFilesystem = $this->createMock(FilesystemOperator::class);
        $filesystem = $this->createMock(Filesystem::class);

        // The SSRF guard must reject before any filesystem access happens.
        $filesystem->expects($this->never())->method('copy');
        $musicallFilesystem->expects($this->never())->method('write');

        $downloader = new RemoteFileDownloader(
            $musicallFilesystem,
            $filesystem,
            $this->createStub(LoggerInterface::class),
        );

        $this->expectException(\InvalidArgumentException::class);
        $downloader->download($url, '/destination');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeUrlProvider(): array
    {
        return [
            'file scheme (local file read)' => ['file:///etc/passwd'],
            'php filter wrapper' => ['php://filter/resource=/etc/passwd'],
            'ftp scheme' => ['ftp://example.com/image.png'],
            'cloud metadata link-local IP' => ['http://169.254.169.254/latest/meta-data/'],
            'loopback IP' => ['http://127.0.0.1/internal'],
            'private RFC1918 IP' => ['http://10.0.0.1/internal'],
            'IPv6 loopback literal' => ['http://[::1]/internal'],
            'IPv4-mapped IPv6 loopback' => ['http://[::ffff:127.0.0.1]/internal'],
            'IPv4-mapped IPv6 link-local metadata' => ['http://[::ffff:169.254.169.254]/'],
            'userinfo trick (real host is metadata IP)' => ['http://google.com@169.254.169.254/secret'],
            'no scheme (bare path)' => ['/etc/passwd'],
        ];
    }

    public function test_a_download_leaves_no_temporary_file(): void
    {
        $storage = new Storage(new UnreliableStorageAdapter());
        $download = $this->downloadOf(self::PNG);
        $downloader = new RemoteFileDownloader($storage, $download, new NullLogger());

        [$filename, $size] = $downloader->download('https://192.0.2.1/picture.png', '/images', validateChecksum: false);

        $this->assertSame(self::PNG, base64_encode($storage->read('/images/' . $filename)));
        $this->assertSame(strlen((string) base64_decode(self::PNG, true)), $size);
        $this->assertNotNull($download->temporaryPath);
        $this->assertFileDoesNotExist($download->temporaryPath);
    }

    public function test_a_download_the_storage_refuses_leaves_no_temporary_file(): void
    {
        $adapter = new UnreliableStorageAdapter();
        $adapter->refusesWrites = true;
        $download = $this->downloadOf(self::PNG);
        $downloader = new RemoteFileDownloader(new Storage($adapter), $download, new NullLogger());

        try {
            $downloader->download('https://192.0.2.1/picture.png', '/images', validateChecksum: false);
            $this->fail('The refusal was expected to be thrown');
        } catch (UnableToWriteFile) {
        }

        $this->assertNotNull($download->temporaryPath);
        $this->assertFileDoesNotExist($download->temporaryPath);
    }

    /** Stands in for the network: the bytes land where the downloader asks for them. */
    private function downloadOf(string $base64Content): Filesystem
    {
        return new class($base64Content) extends Filesystem {
            public ?string $temporaryPath = null;

            public function __construct(private readonly string $base64Content)
            {
            }

            public function copy(string $originFile, string $targetFile, bool $overwriteNewerFiles = false): void
            {
                $this->temporaryPath = $targetFile;
                file_put_contents($targetFile, base64_decode($this->base64Content, true));
            }
        };
    }
}
