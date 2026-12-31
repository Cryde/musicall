<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace\Chat;

use App\Service\BandSpace\Chat\ChatImagePreviewStreamer;
use PHPUnit\Framework\TestCase;

/**
 * The page tells a reduced photo by its longest side, to load the full one only when there is more to see. If the two
 * sizes drift, the viewer keeps showing the small one, with no error anywhere.
 */
class ChatImagePreviewClientMirrorTest extends TestCase
{
    private const string UTIL_PATH = 'assets/js/utils/chatImagePreview.js';

    public function test_the_client_preview_size_matches_the_streamer(): void
    {
        $source = file_get_contents(\dirname(__DIR__, 5) . '/' . self::UTIL_PATH);
        self::assertIsString($source);

        preg_match('/const PREVIEW_EDGE_PX = (\d+)/', $source, $matches);
        self::assertNotEmpty($matches, sprintf('No PREVIEW_EDGE_PX found in %s.', self::UTIL_PATH));

        $serverEdge = (new \ReflectionClassConstant(ChatImagePreviewStreamer::class, 'MAX_EDGE_PX'))->getValue();
        $this->assertSame($serverEdge, (int) $matches[1]);
    }
}
