<?php declare(strict_types=1);

namespace App\Tests\Unit\Http;

use App\Http\ByteRangeStreamedResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Byte ranges on a stored file (#1549), which an `<audio>` needs to seek.
 */
class ByteRangeStreamedResponseTest extends TestCase
{
    private const string CONTENT = 'Hello, MusicAll Files module!';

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

    public function test_an_if_range_gets_the_whole_file_since_nothing_can_validate_it(): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-11', 'HTTP_IF_RANGE' => '"some-etag"']);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::CONTENT, $this->body($response));
    }

    public function test_an_unknown_size_serves_no_range(): void
    {
        $response = $this->prepared(['HTTP_RANGE' => 'bytes=7-11'], size: null);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($response->headers->get('Accept-Ranges'));
        $this->assertSame(self::CONTENT, $this->body($response));
    }

    /**
     * @param array<string, string> $server
     */
    private function prepared(array $server, ?int $size = 29): ByteRangeStreamedResponse
    {
        $stream = fopen('php://temp', 'w+b');
        $this->assertNotFalse($stream);
        fwrite($stream, self::CONTENT);
        rewind($stream);

        return (new ByteRangeStreamedResponse($stream, $size))->prepare(Request::create('/', server: $server));
    }

    private function body(ByteRangeStreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
