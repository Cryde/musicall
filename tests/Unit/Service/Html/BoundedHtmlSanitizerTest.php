<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Html;

use App\Service\Html\BoundedHtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class BoundedHtmlSanitizerTest extends TestCase
{
    /** 30,000 bytes, more than what is read of a content no editor wrote. */
    private const int LONG = 1000;

    #[DataProvider('whatTheEditorsWrite')]
    public function test_a_long_content_of_our_editors_is_read_whole(string $html): void
    {
        $html .= str_repeat('<p>Un paragraphe entier.</p>é', self::LONG);

        self::assertSame($html, $this->sanitizer()->sanitize($html));
        self::assertSame('div: ' . $html, $this->sanitizer()->sanitizeFor('div', $html));
    }

    /** @return iterable<string, array{string}> */
    public static function whatTheEditorsWrite(): iterable
    {
        yield 'text formatting' => ['<h2 style="text-align: center">Titre</h2><p><strong>a</strong> &lt; <u>b</u> > c</p>'];
        yield 'a code block' => ["<pre><code class=\"language-php\">if (a) {\n\tb();\n}</code></pre>"];
        yield 'a link' => ['<a target="_blank" rel="noopener noreferrer nofollow" href="https://musicall.com/?a=1&amp;b=2">lien</a>'];
        yield 'an image and line breaks' => ['<img src="https://musicall.com/a.jpg" alt="Pédale d\'effet"><br><br /><hr>'];
        yield 'a video' => ['<div data-youtube-video=""><iframe width="640" height="480" allowfullscreen="true" autoplay="false" disablekbcontrols="false" enableiframeapi="false" endtime="0" ivloadpolicy="0" loop="false" modestbranding="false" origin="" playlist="" rel="1" src="https://www.youtube-nocookie.com/embed/ROTwFlTS9kY?rel=1" start="0"></iframe></div>'];
        yield 'columns' => ['<div data-type="columns" data-cols="2" class="columns"><div data-type="column"><p>a</p></div></div>'];
        yield 'an attribute with no value' => ['<iframe allowfullscreen></iframe>'];
        yield 'forty attributes' => ['<p' . str_repeat(' a', 40) . '>b</p>'];
    }

    #[DataProvider('otherHtml')]
    public function test_any_other_long_html_is_read_up_to_20000_bytes(string $html): void
    {
        // The accent straddles the limit: it goes whole, half a character would not be text any more.
        $read = str_pad($html, 19999, '.');

        self::assertSame($read, $this->sanitizer()->sanitize($read . 'é, et la suite'));
        self::assertSame('div: ' . $read, $this->sanitizer()->sanitizeFor('div', $read . 'é, et la suite'));
    }

    /** @return iterable<string, array{string}> */
    public static function otherHtml(): iterable
    {
        yield 'an angle bracket typed as is' => ['a < b'];
        yield 'a tag that never ends' => ['<p class="a"'];
        yield 'a value that never ends' => ['<p class="a>b</p>'];
        yield 'a value in single quotes' => ["<p class='a'>b</p>"];
        yield 'a value with no quotes' => ['<p class=a>b</p>'];
        yield 'an attribute glued to the one before' => ['<p class="a"id="b">c</p>'];
        yield 'a tag inside a tag' => ['<p <b>c</p>'];
        yield 'a comment' => ['<!-- a --><p>b</p>'];
        yield 'more than forty attributes' => ['<p' . str_repeat(' a', 41) . '>b</p>'];
    }

    public function test_a_content_is_read_up_to_its_5000th_tag(): void
    {
        $read = str_repeat('<p>Un paragraphe</p>', 2500) . ' et la fin';

        self::assertSame($read, $this->sanitizer()->sanitize($read));
        self::assertSame($read, $this->sanitizer()->sanitize($read . '<p>De trop</p>'));
    }

    /** Around a sanitizer that changes nothing, so a test sees what it was given to read. */
    private function sanitizer(): BoundedHtmlSanitizer
    {
        $inner = $this->createStub(HtmlSanitizerInterface::class);
        $inner->method('sanitize')->willReturnArgument(0);
        $inner->method('sanitizeFor')->willReturnCallback(static fn (string $element, string $input): string => $element . ': ' . $input);

        return new BoundedHtmlSanitizer($inner);
    }
}
