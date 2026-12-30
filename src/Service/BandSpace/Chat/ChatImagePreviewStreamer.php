<?php declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use App\Http\ByteRangeStreamedResponse;
use App\Http\StoredFileResponse;
use Imagine\Exception\Exception as ImagineException;
use Imagine\Gd\Imagine;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Vich\UploaderBundle\Storage\StorageInterface;

/**
 * A photo as the bubble of a conversation shows it, band chat or direct (#1678): the viewer streams the stored one.
 * Kept once made, which takes about half a second in production. The caller has checked the access.
 */
readonly class ChatImagePreviewStreamer
{
    /** The value of the `size` parameter that asks for it. */
    public const string SIZE = 'preview';

    /** Sharp on a dense screen: a bubble shows a photo 192 px high. */
    private const int MAX_EDGE_PX = 640;

    private const int CACHE_TTL = 2_592_000; // 30 days

    public function __construct(
        private StorageInterface $vichStorage,
        private StoredFileResponse $storedFileResponse,
        private ChatImageConverter $imageConverter,
        private CacheInterface $cache,
    ) {
    }

    /**
     * @param object $uploadable the Vich entity holding the photo in `uploadedFile`
     */
    public function stream(object $uploadable, string $mimeType, string $fileName, ?int $size): ByteRangeStreamedResponse
    {
        $preview = $size !== null && $this->isWorthReducing($mimeType, $size) ? $this->previewOf($uploadable, $size) : null;
        if ($preview === null) {
            return $this->storedFileResponse->stream($uploadable, 'uploadedFile', $mimeType, $fileName, $size, inline: true);
        }

        return $this->storedFileResponse->streamBytes(
            $preview,
            $this->identityOf($this->pathOf($uploadable)),
            ChatImageConverter::OUTPUT_MIME_TYPE,
            $fileName,
        );
    }

    /** Called as the photo itself is deleted, or its preview would outlive it by up to 30 days. */
    public function forget(string $path): void
    {
        $this->cache->delete($this->cacheKeyOf($path));
    }

    /** Only the first frame of a GIF would be left, and a version uploaded from Files can be twenty times what the chat accepts. */
    private function isWorthReducing(string $mimeType, int $size): bool
    {
        return $mimeType !== ChatImageConverter::PASSTHROUGH_MIME_TYPE && $size <= ChatImageConverter::MAX_UPLOAD_SIZE;
    }

    /** Null, kept too, when the stored photo is to be shown as it is. */
    private function previewOf(object $uploadable, int $size): ?string
    {
        return $this->cache->get(
            $this->cacheKeyOf($this->pathOf($uploadable)),
            function (ItemInterface $item, bool &$save) use ($uploadable, $size): ?string {
                $item->expiresAfter(self::CACHE_TTL);
                $bytes = $this->read($uploadable);
                if (strlen($bytes) !== $size) {
                    // Cut short on its way from the storage: the next view tries again.
                    $save = false;

                    return null;
                }

                return $this->reduce($bytes);
            },
        );
    }

    /** Every upload is stored under a new path, so a new version from Files gets a preview of its own. */
    private function pathOf(object $uploadable): string
    {
        return (string) $this->vichStorage->resolvePath($uploadable, 'uploadedFile', relative: true);
    }

    private function identityOf(string $path): string
    {
        return $path . '#' . self::MAX_EDGE_PX;
    }

    private function cacheKeyOf(string $path): string
    {
        return 'chat_image_preview_' . hash('sha256', $this->identityOf($path));
    }

    private function read(object $uploadable): string
    {
        $stream = $this->vichStorage->resolveStream($uploadable, 'uploadedFile');
        if ($stream === null) {
            throw new NotFoundHttpException('band_space.file.version_binary_not_found');
        }
        $bytes = stream_get_contents($stream);
        fclose($stream);

        return (string) $bytes;
    }

    private function reduce(string $bytes): ?string
    {
        [$width, $height] = @getimagesizefromstring($bytes) ?: [0, 0];
        if (max($width, $height) <= self::MAX_EDGE_PX || $width * $height > ChatImageConverter::MAX_PIXELS) {
            return null;
        }

        try {
            return $this->imageConverter
                ->fitWithin((new Imagine())->load($bytes), self::MAX_EDGE_PX)
                ->get('webp', ['webp_quality' => ChatImageConverter::WEBP_QUALITY]);
        } catch (ImagineException) {
            // GD cannot read every image a browser shows, an animated WebP for one.
            return null;
        }
    }
}
