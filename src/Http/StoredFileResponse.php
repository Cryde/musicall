<?php declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Vich\UploaderBundle\Storage\StorageInterface;

/**
 * A stored upload streamed back through an access-checked endpoint: the band space files and the chat
 * media of both kinds of conversation (#1247). Serves byte ranges when the size is known (#1549).
 */
readonly class StoredFileResponse
{
    public function __construct(
        private StorageInterface $vichStorage,
        private ContentDisposition $contentDisposition,
    ) {
    }

    /**
     * @param object $uploadable the Vich entity holding the file in `$fieldName`
     * @param bool   $inline     for chat media, which the page shows in place
     */
    public function stream(
        object $uploadable,
        string $fieldName,
        string $mimeType,
        string $fileName,
        ?int $size,
        bool $inline = false,
    ): ByteRangeStreamedResponse {
        $stream = $this->vichStorage->resolveStream($uploadable, $fieldName);
        if ($stream === null) {
            throw new NotFoundHttpException('band_space.file.version_binary_not_found');
        }

        // Every upload is stored under a new path, so the path stands for the bytes.
        $identity = (string) $this->vichStorage->resolvePath($uploadable, $fieldName);

        return $this->respond($stream, $size, $identity, $mimeType, $fileName, $inline);
    }

    /**
     * Bytes made from a stored upload, such as a smaller photo (#1678), which the page shows in place.
     *
     * @param string $identity changes whenever the bytes do
     */
    public function streamBytes(string $bytes, string $identity, string $mimeType, string $fileName): ByteRangeStreamedResponse
    {
        $stream = fopen('php://memory', 'r+b');
        if ($stream === false) {
            throw new \RuntimeException('Could not open a memory stream');
        }
        fwrite($stream, $bytes);
        rewind($stream);

        return $this->respond($stream, strlen($bytes), $identity, $mimeType, $fileName, inline: true);
    }

    /**
     * @param resource $stream
     */
    private function respond($stream, ?int $size, string $identity, string $mimeType, string $fileName, bool $inline): ByteRangeStreamedResponse
    {
        // Hashed, because a storage path stays private.
        $response = new ByteRangeStreamedResponse($stream, $size, hash('sha256', $identity));
        $response->headers->set('Content-Type', $mimeType);
        // Stop browsers from MIME-sniffing the body into an executable type
        // (defence-in-depth alongside the attachment disposition below).
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // ContentDisposition sanitises the (user-supplied) original filename so a
        // non-ASCII or "/"-containing name cannot 500 the download.
        $response->headers->set(
            'Content-Disposition',
            $inline ? $this->contentDisposition->inline($fileName) : $this->contentDisposition->attachment($fileName),
        );

        return $response;
    }
}
