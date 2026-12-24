<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Html;

use App\Service\Html\TextToHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What a member typed is what the page shows (#1580): nothing is taken out, nothing becomes markup. */
class TextToHtmlTest extends TestCase
{
    #[DataProvider('typedTexts')]
    public function test_every_character_typed_is_shown(string $typed, string $expected): void
    {
        self::assertSame($expected, TextToHtml::convert($typed));
    }

    /** @return iterable<string, array{string, string}> */
    public static function typedTexts(): iterable
    {
        yield 'nothing' => ['', ''];
        yield 'words' => ['on répète mardi 🎸', 'on répète mardi 🎸'];
        yield 'a word in angle brackets' => ['mets <ton pseudo> ici', 'mets &lt;ton pseudo&gt; ici'];
        yield 'an address in angle brackets' => [
            'Jean Dupont <jean@example.com> avant vendredi',
            'Jean Dupont &lt;jean@example.com&gt; avant vendredi',
        ];
        yield 'a comparison' => ['si a < b et b > c', 'si a &lt; b et b &gt; c'];
        yield 'markup' => ['<b>gras</b><br>', '&lt;b&gt;gras&lt;/b&gt;&lt;br&gt;'];
        yield 'an entity' => ['écris &lt; et &amp;', 'écris &amp;lt; et &amp;amp;'];
        // Installed app builds decode `&#039;` and not `&apos;`.
        yield 'quotes' => ['l\'accord "Am"', 'l&#039;accord &quot;Am&quot;'];
        yield 'characters that mean nothing in HTML' => ['a = b + c, `d` @e #f', 'a = b + c, `d` @e #f'];
    }

    #[DataProvider('lineBreaks')]
    public function test_a_line_break_is_shown_whatever_it_was_typed_on(string $typed, string $expected): void
    {
        self::assertSame($expected, TextToHtml::convert($typed));
    }

    /** @return iterable<string, array{string, string}> */
    public static function lineBreaks(): iterable
    {
        yield 'Unix' => ["un\ndeux", "un<br />\ndeux"];
        yield 'Windows' => ["un\r\ndeux", "un<br />\ndeux"];
        yield 'old Mac' => ["un\rdeux", "un<br />\ndeux"];
        yield 'a blank line' => ["un\r\n\r\ndeux", "un<br />\n<br />\ndeux"];
    }
}
