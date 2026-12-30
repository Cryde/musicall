<?php declare(strict_types=1);

namespace App\Service\BandSpace\Chat;

use Imagine\Filter\Basic\Autorotate;
use Imagine\Gd\Imagine;
use Imagine\Image\Box;
use Imagine\Image\ImageInterface;
use Symfony\Component\HttpFoundation\File\File;
use Vich\UploaderBundle\FileAbstraction\ReplacingFile;

/**
 * Turns a pasted or dropped chat image into what is stored (#973): WebP, long edge capped, never
 * upscaled, metadata gone.
 *
 * Re-encoding is also what strips EXIF, so a phone photo stops carrying its GPS position. Orientation
 * is applied first for that very reason: once EXIF is gone, a portrait photo would land sideways.
 */
readonly class ChatImageConverter
{
    /** Long enough for a photographed setlist or rider page to stay readable. */
    public const int MAX_EDGE_PX = 1600;

    public const string OUTPUT_MIME_TYPE = 'image/webp';

    /** SVG stays out, as it does for every band space file: it can carry inline scripts. */
    public const array ACCEPTED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const int MAX_UPLOAD_SIZE = 25_000_000;

    /**
     * GD decodes to four bytes a pixel before anything is resized, so this caps the memory one upload
     * can take (about 120 MB, under the 256 MB limit) and refuses a decompression bomb unread.
     */
    public const int MAX_PIXELS = 30_000_000;

    public const int WEBP_QUALITY = 82;

    /** GD would keep only the first frame, so an animated GIF is stored as it came. */
    public const string PASSTHROUGH_MIME_TYPE = 'image/gif';

    public function convert(File $image, string $mimeType): ConvertedChatImage
    {
        if ($mimeType === self::PASSTHROUGH_MIME_TYPE) {
            return new ConvertedChatImage($image, $mimeType, false);
        }

        $converted = $this->fitWithin((new Imagine())->open($image->getPathname()), self::MAX_EDGE_PX);

        $path = tempnam(sys_get_temp_dir(), 'chat_image_');
        if ($path === false) {
            throw new \RuntimeException('Could not create a temporary file for a chat image');
        }
        try {
            $converted->save($path, ['format' => 'webp', 'webp_quality' => self::WEBP_QUALITY]);
        } catch (\Throwable $e) {
            unlink($path);
            throw $e;
        }

        // ReplacingFile, not File: VichUploader silently skips anything that is not an upload or one.
        return new ConvertedChatImage(new ReplacingFile($path), self::OUTPUT_MIME_TYPE, true);
    }

    /** Upright, without its metadata, and never upscaled. */
    public function fitWithin(ImageInterface $image, int $maxEdgePx): ImageInterface
    {
        $size = $image->getSize();
        $ratio = $maxEdgePx / max($size->getWidth(), $size->getHeight());
        if ($ratio < 1) {
            $image->resize(
                new Box(max(1, (int) round($size->getWidth() * $ratio)), max(1, (int) round($size->getHeight() * $ratio))),
                ImageInterface::FILTER_LANCZOS,
            );
        }
        // Last: GD turns a photo into a second one, and two at full size do not fit under the memory limit.
        (new Autorotate())->apply($image);
        $image->strip();

        return $image;
    }
}
