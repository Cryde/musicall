<?php declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ByteRangeStreamedResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Byte ranges on a stored file (#1549), which an `<audio>` needs to seek.
 */
class ByteRangeStreamedResponseTest extends TestCase
{
    private const string CONTENT = 'Hello, MusicAll Files module!';
    private const string ETAG = '"the-etag"';

    /**
     * @param array{int, int}|false|null $expected
     */
    #[DataProvider('ranges')]
    public function test_a_range_header_is_read_as_rfc_9110_reads_it(string $header, int $size, array|false|null $expected): void
    {
        $this->assertSame($expected, ByteRangeStreamedResponse::byteRange($header, $size));
    }

    /**
     * @return iterable<string, array{string, int, array{int, int}|false|null}>
     */
    public static function ranges(): iterable
    {
        yield 'a closed range' => ['bytes=0-4', 30, [0, 4]];
        yield 'the probe Safari sends first' => ['bytes=0-1', 30, [0, 1]];
        yield 'an open range runs to the end' => ['bytes=7-', 30, [7, 29]];
        yield 'a last byte past the end is the end' => ['bytes=7-999', 30, [7, 29]];
        yield 'the last bytes' => ['bytes=-8', 30, [22, 29]];
        yield 'more last bytes than the file holds is the whole file' => ['bytes=-99', 30, [0, 29]];
        yield 'the unit is case insensitive' => ['Bytes=0-4', 30, [0, 4]];
        yield 'a first byte past the end is unsatisfiable' => ['bytes=30-', 30, false];
        yield 'zero last bytes is unsatisfiable' => ['bytes=-0', 30, false];
        yield 'an empty file satisfies no range' => ['bytes=0-', 0, false];
        yield 'an overflowing first byte is unsatisfiable' => ['bytes=99999999999999999999999-', 30, false];
        yield 'a last byte before the first is ignored' => ['bytes=5-2', 30, null];
        yield 'several ranges are ignored' => ['bytes=0-1,5-6', 30, null];
        yield 'another unit is ignored' => ['items=0-4', 30, null];
        yield 'no bound at all is ignored' => ['bytes=-', 30, null];
        yield 'a trailing null byte is ignored' => ["bytes=0-4\0", 30, null];
        yield 'a trailing newline is ignored' => ["bytes=0-4\n", 30, null];
    }

    public function test_a_range_streams_only_its_bytes(): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-11']);

        $this->assertSame(206, $response->getStatusCode());
        $this->assertSame('bytes 7-11/29', $response->headers->get('Content-Range'));
        $this->assertSame('5', $response->headers->get('Content-Length'));
        $this->assertSame('bytes', $response->headers->get('Accept-Ranges'));
        $this->assertSame('Music', $this->body($response));
    }

    public function test_no_range_streams_the_whole_file_and_says_ranges_are_served(): void
    {
        $response = $this->prepared([]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('Content-Range'));
        $this->assertSame('29', $response->headers->get('Content-Length'));
        $this->assertSame('bytes', $response->headers->get('Accept-Ranges'));
        $this->assertSame(self::ETAG, $response->headers->get('ETag'));
        $this->assertSame(self::CONTENT, $this->body($response));
    }

    public function test_an_unsatisfiable_range_answers_416_with_no_body(): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=29-']);

        $this->assertSame(416, $response->getStatusCode());
        $this->assertSame('bytes */29', $response->headers->get('Content-Range'));
        $this->assertSame('0', $response->headers->get('Content-Length'));
        $this->assertSame('', $this->body($response));
    }

    public function test_an_ignored_range_streams_the_whole_file(): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=0-1,5-6']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::CONTENT, $this->body($response));
    }

    /**
     * Chrome resumes with If-Range, Firefox with If-Match, and so do the parallel requests of Chrome.
     *
     * @param array<string, string> $condition
     */
    #[DataProvider('conditionsThatHold')]
    public function test_a_range_that_names_the_etag_gets_the_rest_of_the_file(array $condition): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-'] + $condition);

        $this->assertSame(206, $response->getStatusCode());
        $this->assertSame('bytes 7-28/29', $response->headers->get('Content-Range'));
        $this->assertSame(self::ETAG, $response->headers->get('ETag'));
        $this->assertSame('MusicAll Files module!', $this->body($response));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function conditionsThatHold(): iterable
    {
        yield 'If-Range' => [['HTTP_IF_RANGE' => self::ETAG]];
        yield 'If-Match' => [['HTTP_IF_MATCH' => self::ETAG]];
        yield 'If-Match with a list' => [['HTTP_IF_MATCH' => '"another-etag", "the-etag"']];
        yield 'If-Match with any file' => [['HTTP_IF_MATCH' => '*']];
    }

    #[DataProvider('ifRangesOfAnotherFile')]
    public function test_an_if_range_that_does_not_match_gets_the_whole_file(string $ifRange): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_RANGE' => $ifRange]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('Content-Range'));
        $this->assertSame('29', $response->headers->get('Content-Length'));
        $this->assertSame(self::CONTENT, $this->body($response));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ifRangesOfAnotherFile(): iterable
    {
        yield 'another file' => ['"another-etag"'];
        yield 'the same ETag, weak' => ['W/"the-etag"'];
        yield 'the same ETag, unquoted' => ['the-etag'];
        yield 'a date' => ['Fri, 25 Dec 2026 10:00:00 GMT'];
        yield 'empty' => [''];
    }

    #[DataProvider('ifMatchesOfAnotherFile')]
    public function test_an_if_match_that_does_not_match_gets_nothing(string $ifMatch, ?int $size): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_MATCH' => $ifMatch], $size);

        $this->assertSame(412, $response->getStatusCode());
        $this->assertSame('0', $response->headers->get('Content-Length'));
        $this->assertNull($response->headers->get('Content-Range'));
        $this->assertSame('', $this->body($response));
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function ifMatchesOfAnotherFile(): iterable
    {
        yield 'another file' => ['"another-etag"', 29];
        yield 'the same ETag, weak' => ['W/"the-etag"', 29];
        yield 'another file, of unknown size' => ['"another-etag"', null];
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('resumptions')]
    public function test_a_request_resumes_a_download_past_the_first_byte_and_with_the_etag(array $server, ?int $size, bool $expected): void
    {
        $request = Request::create('/', server: $server);

        $this->assertSame($expected, $this->response($size)->isResumedBy($request));
    }

    /**
     * @return iterable<string, array{array<string, string>, int|null, bool}>
     */
    public static function resumptions(): iterable
    {
        yield 'with If-Range' => [['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_RANGE' => self::ETAG], 29, true];
        yield 'with If-Match' => [['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_MATCH' => self::ETAG], 29, true];
        yield 'no range' => [['HTTP_IF_RANGE' => self::ETAG], 29, false];
        yield 'from the first byte' => [['HTTP_RANGE' => 'bytes=0-', 'HTTP_IF_RANGE' => self::ETAG], 29, false];
        yield 'without an ETag' => [['HTTP_RANGE' => 'bytes=1-'], 29, false];
        yield 'any file' => [['HTTP_RANGE' => 'bytes=1-', 'HTTP_IF_MATCH' => '*'], 29, false];
        yield 'another file, which gets the whole file' => [['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_RANGE' => '"another-etag"'], 29, false];
        yield 'another file, which gets nothing' => [['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_MATCH' => '"another-etag"'], 29, true];
        yield 'an unknown size' => [['HTTP_RANGE' => 'bytes=7-', 'HTTP_IF_RANGE' => self::ETAG], null, false];
    }

    #[TestWith([self::ETAG])]
    #[TestWith(['W/"the-etag"'])]
    #[TestWith(['"another-etag"'])]
    public function test_an_unknown_size_serves_no_range(string $ifRange): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-11', 'HTTP_IF_RANGE' => $ifRange], size: null);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('Accept-Ranges'));
        $this->assertSame(self::ETAG, $response->headers->get('ETag'));
        $this->assertSame(self::CONTENT, $this->body($response));
    }

    /**
     * @param array<string, string> $server
     */
    private function prepared(array $server, ?int $size = 29): ByteRangeStreamedResponse
    {
        return $this->response($size)->prepare(Request::create('/', server: $server));
    }

    private function response(?int $size): ByteRangeStreamedResponse
    {
        $stream = fopen('php://temp', 'w+b');
        $this->assertNotFalse($stream);
        fwrite($stream, self::CONTENT);
        rewind($stream);

        return new ByteRangeStreamedResponse($stream, $size, 'the-etag');
    }

    private function body(ByteRangeStreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
