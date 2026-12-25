<?php

declare(strict_types=1);

namespace App\Tests\Integration\Sanitizer;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

class ForumSanitizerTest extends KernelTestCase
{
    private HtmlSanitizerInterface $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = static::getContainer()->get('html_sanitizer.sanitizer.app.forum_sanitizer');
        parent::setUp();
    }

    #[DataProvider('whatTheEditorWrites')]
    public function test_allows_what_the_editor_writes(string $html): void
    {
        $this->assertSame($html, $this->sanitizer->sanitize($html));
    }

    /** @return iterable<string, array{string}> */
    public static function whatTheEditorWrites(): iterable
    {
        yield 'bold and italic' => ['<p><strong>a</strong> <em>b</em></p>'];
        yield 'underline, strike and inline code' => ['<p><u>a</u> <s>b</s> <code>c</code></p>'];
        yield 'a code block and its line breaks' => ["<pre><code>if (a) {\n    b();\n}</code></pre>"];
        yield 'a video' => ['<div data-youtube-video><iframe src="https://www.youtube-nocookie.com/embed/ROTwFlTS9kY"></iframe></div>'];
    }

    public function test_keeps_the_end_of_a_long_post(): void
    {
        $html = str_repeat('<p>' . str_repeat('é', 500) . '</p>', 100) . '<p>La fin</p>';
        $this->assertStringEndsWith('</p><p>La fin</p>', $this->sanitizer->sanitize($html));
    }

    public function test_reads_a_post_up_to_its_5000th_tag(): void
    {
        $this->assertSame(5000, substr_count($this->sanitizer->sanitize(str_repeat('<em>', 50000)), '<em>'));
    }

    /** The forum editor aligns nothing, so a post carries no style at all. */
    public function test_blocks_every_style(): void
    {
        $html = '<p style="text-align: center">a <u style="color: red">b</u></p><pre style="position: fixed">c</pre>';
        $this->assertSame('<p>a <u>b</u></p><pre>c</pre>', $this->sanitizer->sanitize($html));
    }

    public function test_blocks_scripts_and_event_handlers(): void
    {
        $html = '<script>a()</script><p onclick="a()"><u onclick="a()">a</u><s onclick="a()">b</s><code onclick="a()">c</code></p><pre onclick="a()">d</pre>';
        $this->assertSame('<p><u>a</u><s>b</s><code>c</code></p><pre>d</pre>', $this->sanitizer->sanitize($html));
    }

    public function test_blocks_a_video_from_another_host(): void
    {
        $this->assertSame('<iframe></iframe>', $this->sanitizer->sanitize('<iframe src="https://player.vimeo.com/video/123"></iframe>'));
    }
}
