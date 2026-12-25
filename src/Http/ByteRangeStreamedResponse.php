<?php declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A stored file streamed with byte ranges (#1549): an `<audio>` seeks by asking for one, and Safari plays nothing from a
 * URL that serves none. Answered in prepare(), like BinaryFileResponse, so no caller has to pass the request.
 *
 * The ETag lets a browser resume a cut download without mixing two files (#1590): Chrome names it in If-Range, Firefox in
 * If-Match.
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
     * @param string   $etag   changes whenever the bytes do
     */
    public function __construct(private $stream, private readonly ?int $size, string $etag)
    {
        parent::__construct($this->streamBody(...));
        $this->setEtag($etag);
        if ($size !== null) {
            $this->headers->set('Content-Length', (string) $size);
        }
    }

    public function prepare(Request $request): static
    {
        parent::prepare($request);

        $ifMatch = $request->headers->get('If-Match');
        if ($ifMatch !== null && !self::matchesAnyFile($ifMatch) && !$this->isNamedIn($ifMatch)) {
            $this->sendNothing(Response::HTTP_PRECONDITION_FAILED);

            return $this;
        }

        if ($this->size === null) {
            return $this;
        }
        $this->headers->set('Accept-Ranges', 'bytes');

        $bounds = $this->requestedBounds($request);
        if ($bounds === false) {
            $this->headers->set('Content-Range', 'bytes */' . $this->size);
            $this->sendNothing(Response::HTTP_REQUESTED_RANGE_NOT_SATISFIABLE);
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
     * Whether the request goes on with a download already begun: it starts past the first byte, and names an ETag, which
     * only an earlier answer can have given. Without the ETag, asking from byte 1 would pass for a resumption.
     */
    public function isResumedBy(Request $request): bool
    {
        $bounds = $this->requestedBounds($request);

        // The ETag of another file is no way around: If-Range then has no bounds, and If-Match gets a 412.
        return is_array($bounds) && $bounds[0] > 0
            && ($request->headers->has('If-Range') || !self::matchesAnyFile($request->headers->get('If-Match', '*')));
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

    /**
     * @return array{int, int}|false|null as byteRange(), null for the whole file
     */
    private function requestedBounds(Request $request): array|false|null
    {
        $range = $request->headers->get('Range');
        if ($this->size === null || $range === null || !$request->isMethod(Request::METHOD_GET)) {
            return null;
        }
        // Another file's ETag, a weak one or a date: the whole file is the safe answer.
        $ifRange = $request->headers->get('If-Range');
        if ($ifRange !== null && $ifRange !== $this->getEtag()) {
            return null;
        }

        return self::byteRange($range, $this->size);
    }

    private static function matchesAnyFile(string $ifMatch): bool
    {
        return trim($ifMatch) === '*';
    }

    private function isNamedIn(string $etagList): bool
    {
        return in_array($this->getEtag(), array_map(trim(...), explode(',', $etagList)), true);
    }

    private function sendNothing(int $statusCode): void
    {
        $this->setStatusCode($statusCode);
        $this->headers->set('Content-Length', '0');
        $this->length = 0;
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
