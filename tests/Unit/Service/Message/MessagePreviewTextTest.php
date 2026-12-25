<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Message;

use App\Service\Message\MessagePreviewText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** A message is stored as it was typed, and that is what its preview says (#1580). */
class MessagePreviewTextTest extends TestCase
{
    #[DataProvider('typedMessages')]
    public function test_a_message_on_one_line_keeps_every_word_typed(string $typed, string $expected): void
    {
        self::assertSame($expected, MessagePreviewText::collapse($typed));
    }

    /** @return iterable<string, array{string, string}> */
    public static function typedMessages(): iterable
    {
        yield 'words' => ['Faut penser au câble XLR', 'Faut penser au câble XLR'];
        yield 'a word in angle brackets' => ['mets <ton pseudo> ici', 'mets <ton pseudo> ici'];
        yield 'a comparison' => ['on commence < 20h, fin > 23h', 'on commence < 20h, fin > 23h'];
        // Not decoded: the reader of a plain text decodes nothing either.
        yield 'an entity' => ['écris &lt; et &amp;', 'écris &lt; et &amp;'];
        yield 'blanks and line breaks' => ["\n le câble \n\n  les piles  ", 'le câble les piles'];
    }
}
