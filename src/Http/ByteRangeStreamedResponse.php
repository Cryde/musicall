<?php declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A stored file streamed with byte ranges (#1549): an `<audio>` seeks by asking for one, and Safari plays nothing from a
 * URL that serves none. Answered in prepare(), like BinaryFileResponse, so no caller has to pass the request.
 *
 * The object storage stream cannot seek, so a range starting at byte N reads and drops N bytes on the server.
 */
final class ByteRangeStreamedResponse extends StreamedResponse
{
    private const int CHUNK_BYTES = 8192;

    private int $offset = 0;

    /** Null streams to the end. */
    private ?int $length = null;

    /**
     * @param resource $stream
     * @param int|null $size   no ranges without it
     */
    public function __construct(private $stream, private readonly ?int $size)
    {
        parent::__construct($this->streamBody(...));
        if ($size !== null) {
            $this->headers->set('Content-Length', (string) $size);
        }
    }

    public function prepare(Request $request): static
    {
        parent::prepare($request);

        if ($this->size === null) {
            return $this;
        }
        $this->headers->set('Accept-Ranges', 'bytes');

        // An If-Range cannot be checked, since nothing here sends a validator: the whole file is the safe answer.
        $range = $request->headers->get('Range');
        if ($range === null || !$request->isMethod(Request::METHOD_GET) || $request->headers->has('If-Range')) {
            return $this;
        }

        $bounds = self::byteRange($range, $this->size);
        if ($bounds === false) {
            $this->setStatusCode(Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE);
            $this->headers->set('Content-Range', 'bytes */' . $this->size);
            $this->headers->set('Content-Length', '0');
            $this->length = 0;
        } elseif ($bounds !== null) {
            [$this->offset, $last] = $bounds;
            $this->length = $last - $this->offset + 1;
            $this->setStatusCode(Response::HTTP_PARTIAL_CONTENT);
            $this->headers->set('Content-Range', sprintf('bytes %d-%d/%d', $this->offset, $last, $this->size));
            $this->headers->set('Content-Length', (string) $this->length);
        }

        return $this;
    }

    /**
     * One `bytes=` range as RFC 9110 reads it. Null when the header is to be ignored, which is what a malformed or
     * multi-range header gets: the whole file. False when nothing of the file is in the range.
     *
     * @return array{int, int}|false|null first and last byte, both included
     */
    public static function byteRange(string $header, int $size): array|false|null
    {
        if (preg_match('/^bytes=(\d*)-(\d*)\z/i', $header, $matches) !== 1) {
            return null;
        }
        [, $first, $last] = $matches;

        if ($first === '') {
            if ($last === '') {
                return null;
            }
            $suffixLength = (int) $last;

            return $suffixLength === 0 || $size === 0 ? false : [max(0, $size - $suffixLength), $size - 1];
        }

        $start = (int) $first;
        if ($last !== '' && (int) $last < $start) {
            return null;
        }
        if ($start >= $size) {
            return false;
        }

        return [$start, $last === '' ? $size - 1 : min((int) $last, $size - 1)];
    }

    private function streamBody(): void
    {
        try {
            if ($this->length === 0) {
                return;
            }
            $this->skip($this->offset);

            $output = fopen('php://output', 'wb');
            if ($output === false) {
                return;
            }
            stream_copy_to_stream($this->stream, $output, $this->length);
            fclose($output);
        } finally {
            fclose($this->stream);
        }
    }

    private function skip(int $bytes): void
    {
        while ($bytes > 0 && !feof($this->stream)) {
            $read = fread($this->stream, min(self::CHUNK_BYTES, $bytes));
            if ($read === false || $read === '') {
                return;
            }
            $bytes -= strlen($read);
        }
    }
}
