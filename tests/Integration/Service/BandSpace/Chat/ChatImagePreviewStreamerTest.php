<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\BandSpace\Chat;

use App\Entity\Message\MessageFile;
use App\Http\ByteRangeStreamedResponse;
use App\Http\StoredFileResponse;
use App\Service\BandSpace\Chat\ChatImageConverter;
use App\Service\BandSpace\Chat\ChatImagePreviewStreamer;
use App\Service\File\StoredFileRemover;
use App\Tests\Factory\Message\MessageFileFactory;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** The small version of a chat photo (#1678), which a bubble shows instead of the stored one. */
#[ResetDatabase]
class ChatImagePreviewStreamerTest extends KernelTestCase
{
    public function test_a_large_photo_comes_back_small_and_as_webp(): void
    {
        $photo = $this->webp(1600, 1200);
        $response = $this->preview($this->stored($photo, 'image/webp'));

        $bytes = $this->bytesOf($response);
        $this->assertSame([640, 480, IMAGETYPE_WEBP], $this->dimensionsAndType($bytes));
        $this->assertSame('image/webp', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('inline; filename=photo.webp', $response->headers->get('Content-Disposition'));
        $this->assertSame((string) strlen($bytes), $response->headers->get('Content-Length'));
    }

    public function test_it_is_made_once(): void
    {
        $file = $this->stored($this->webp(1600, 1200), 'image/webp');
        $first = $this->bytesOf($this->preview($file));

        // Gone from the storage, so only what was kept can answer.
        $this->filesystem()->delete($this->pathOf($file));

        $this->assertSame($first, $this->bytesOf($this->preview($file)));
    }

    /** Deleted for good means the small one too, not 30 days later. */
    public function test_it_goes_with_the_photo(): void
    {
        $file = $this->stored($this->webp(1600, 1200), 'image/webp');
        $this->preview($file);

        self::getContainer()->get(StoredFileRemover::class)->removeFilesOf($file);

        $this->expectException(NotFoundHttpException::class);
        $this->preview($file);
    }

    public function test_a_photo_cut_short_by_the_storage_is_tried_again(): void
    {
        $photo = $this->webp(1600, 1200);
        $cutShort = substr($photo, 0, -10);
        $file = $this->stored($cutShort, 'image/webp');
        $file->size = strlen($photo);
        $this->assertSame($cutShort, $this->bytesOf($this->preview($file)));

        $this->filesystem()->write($this->pathOf($file), $photo);

        $this->assertSame([640, 480, IMAGETYPE_WEBP], $this->dimensionsAndType($this->bytesOf($this->preview($file))));
    }

    public function test_a_new_version_gets_its_own(): void
    {
        $file = $this->stored($this->webp(1600, 1200), 'image/webp');
        $this->preview($file);

        $file->storagePath = 'version-2.webp';
        $newVersion = $this->webp(1200, 1600);
        $file->size = strlen($newVersion);
        $this->filesystem()->write($this->pathOf($file), $newVersion);

        $this->assertSame([480, 640, IMAGETYPE_WEBP], $this->dimensionsAndType($this->bytesOf($this->preview($file))));
    }

    public function test_a_browser_never_takes_one_for_the_other(): void
    {
        $file = $this->stored($this->webp(1600, 1200), 'image/webp');
        $stored = self::getContainer()->get(StoredFileResponse::class)->stream($file, 'uploadedFile', 'image/webp', 'photo.webp', $file->size, inline: true);

        $this->assertNotSame($stored->getEtag(), $this->preview($file)->getEtag());
    }

    /** A version uploaded from Files is stored as it came, its orientation only written in its EXIF. */
    public function test_a_photo_stored_on_its_side_comes_back_upright(): void
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(2000, 1000));
        $sideways = $this->withExifOrientation((string) ob_get_clean(), 6);

        $bytes = $this->bytesOf($this->preview($this->stored($sideways, 'image/jpeg')));

        $this->assertSame([320, 640, IMAGETYPE_WEBP], $this->dimensionsAndType($bytes));
    }

    public function test_what_gains_nothing_or_cannot_be_reduced_is_served_as_it_is(): void
    {
        ob_start();
        imagegif(imagecreatetruecolor(900, 900));
        $gif = (string) ob_get_clean();
        $small = $this->webp(640, 480);

        foreach ([[$gif, 'image/gif'], [$small, 'image/webp'], ['not a photo', 'image/webp']] as [$bytes, $mimeType]) {
            $response = $this->preview($this->stored($bytes, $mimeType));

            $this->assertSame($bytes, $this->bytesOf($response));
            $this->assertSame($mimeType, $response->headers->get('Content-Type'));
        }
    }

    /** Files takes 500 MB, which would not fit in memory. */
    public function test_a_file_over_what_the_chat_accepts_is_not_even_read(): void
    {
        $photo = $this->webp(1600, 1200);
        $file = $this->stored($photo, 'image/webp');
        $file->size = ChatImageConverter::MAX_UPLOAD_SIZE + 1;

        $this->assertSame($photo, $this->bytesOf($this->preview($file)));
    }

    private function preview(MessageFile $file): ByteRangeStreamedResponse
    {
        return self::getContainer()->get(ChatImagePreviewStreamer::class)->stream($file, $file->mimeType, $file->originalName, $file->size);
    }

    private function stored(string $bytes, string $mimeType): MessageFile
    {
        $file = MessageFileFactory::new([
            'mimeType' => $mimeType,
            'size' => strlen($bytes),
            'storagePath' => 'preview-' . bin2hex(random_bytes(4)),
        ])->create();
        $this->filesystem()->write($this->pathOf($file), $bytes);

        return $file;
    }

    private function pathOf(MessageFile $file): string
    {
        return '/message_files/' . $file->thread->id . '/' . $file->storagePath;
    }

    private function filesystem(): FilesystemOperator
    {
        return self::getContainer()->get('oneup_flysystem.musicall_filesystem');
    }

    private function bytesOf(ByteRangeStreamedResponse $response): string
    {
        $response->prepare(new Request());
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }

    /** @return array{int, int, int} */
    private function dimensionsAndType(string $bytes): array
    {
        $size = getimagesizefromstring($bytes);
        $this->assertIsArray($size);

        return [$size[0], $size[1], $size[2]];
    }

    private function webp(int $width, int $height): string
    {
        ob_start();
        imagewebp(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }

    /** The APP1 segment GD cannot write: a big endian TIFF header, and one entry, 0x0112 (Orientation). */
    private function withExifOrientation(string $jpeg, int $orientation): string
    {
        $payload = "Exif\x00\x00MM\x00\x2A\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00\x00\x00\x00\x00";

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload . substr($jpeg, 2);
    }
}
