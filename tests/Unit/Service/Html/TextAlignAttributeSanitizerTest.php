<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Html;

use App\Service\Html\TextAlignAttributeSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** A `style` comes out as one of four alignments or not at all (#1580). */
class TextAlignAttributeSanitizerTest extends TestCase
{
    private TextAlignAttributeSanitizer $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new TextAlignAttributeSanitizer();
    }

    public function test_it_answers_for_the_style_of_every_element(): void
    {
        self::assertNull($this->sanitizer->getSupportedElements());
        self::assertSame(['style'], $this->sanitizer->getSupportedAttributes());
    }

    #[DataProvider('stylesHoldingAnAlignment')]
    public function test_it_keeps_the_alignment_alone(string $style, string $expected): void
    {
        self::assertSame($expected, $this->sanitize($style));
    }

    /** @return iterable<string, array{string, string}> */
    public static function stylesHoldingAnAlignment(): iterable
    {
        yield 'left' => ['text-align: left', 'text-align: left'];
        yield 'center' => ['text-align: center', 'text-align: center'];
        yield 'right' => ['text-align: right', 'text-align: right'];
        yield 'justify' => ['text-align: justify', 'text-align: justify'];
        yield 'ended by a semicolon' => ['text-align: center;', 'text-align: center'];
        yield 'without a space' => ['text-align:center', 'text-align: center'];
        yield 'in capitals' => ['TEXT-ALIGN: CENTER', 'text-align: center'];
        yield 'before something else' => ['text-align: right; color: red', 'text-align: right'];
        yield 'after something else' => ['color: red; text-align: right', 'text-align: right'];
        yield 'between two others' => ["color: red;\n text-align : right ;position: fixed", 'text-align: right'];
    }

    #[DataProvider('stylesHoldingNone')]
    public function test_it_drops_a_style_without_an_alignment(string $style): void
    {
        self::assertNull($this->sanitize($style));
    }

    /** @return iterable<string, array{string}> */
    public static function stylesHoldingNone(): iterable
    {
        yield 'empty' => [''];
        yield 'another property' => ['color: red'];
        yield 'an image' => ['background: url(https://example.com/a.png)'];
        yield 'a property ending the same way' => ['x-text-align: center'];
        yield 'a property starting the same way' => ['text-align-last: center'];
        yield 'another value' => ['text-align: start'];
        yield 'a longer value' => ['text-align: center url(https://example.com/a.png)'];
        yield 'a value starting the same way' => ['text-align: centered'];
        yield 'no value' => ['text-align:'];
        yield 'no property' => ['center'];
    }

    private function sanitize(string $style): ?string
    {
        return $this->sanitizer->sanitizeAttribute('p', 'style', $style, new HtmlSanitizerConfig());
    }
}
