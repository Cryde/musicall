<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\BandSpace;

use App\Service\BandSpace\ChatMentionRenderer;
use App\Tests\Double\CatalogueTranslator;
use PHPUnit\Framework\TestCase;

/**
 * The renderer's output goes straight into a `v-html`, so these are security tests as much as
 * rendering ones (#964).
 */
class ChatMentionRendererTest extends TestCase
{
    private const string ALICE = '550e8400-e29b-41d4-a716-446655440000';
    private const string BOB = '6ba7b810-9dad-11d1-80b4-00c04fd430c8';

    private ChatMentionRenderer $renderer;

    protected function setUp(): void
    {
        $this->renderer = new ChatMentionRenderer(CatalogueTranslator::in('fr'));
    }

    public function test_it_names_the_mentioned_member(): void
    {
        self::assertSame(
            'salut <span class="chat-mention">@alice</span>',
            $this->renderer->render('salut @[' . self::ALICE . ']', [self::ALICE => 'alice']),
        );
    }

    public function test_it_names_a_member_between_angle_brackets(): void
    {
        self::assertSame(
            'demande à &lt;<span class="chat-mention">@alice</span>&gt; si a &lt; b',
            $this->renderer->render('demande à <@[' . self::ALICE . ']> si a < b', [self::ALICE => 'alice']),
        );
    }

    public function test_a_username_cannot_carry_markup_into_the_page(): void
    {
        // The whole reason this runs server side. Nothing has escaped the username before this, and
        // autoLink on the client does no escaping of its own.
        self::assertSame(
            '<span class="chat-mention">@&lt;script&gt;alert(1)&lt;/script&gt;</span>',
            $this->renderer->render(
                '@[' . self::ALICE . ']',
                [self::ALICE => '<script>alert(1)</script>'],
            ),
        );
    }

    public function test_a_quote_in_a_username_cannot_break_out_of_the_class_attribute(): void
    {
        self::assertSame(
            '<span class="chat-mention">@a&quot; onmouseover=&quot;x</span>',
            $this->renderer->render('@[' . self::ALICE . ']', [self::ALICE => 'a" onmouseover="x']),
        );
    }

    public function test_tous_prints_itself_and_needs_no_lookup(): void
    {
        self::assertSame(
            '<span class="chat-mention">@tous</span> répète annulée',
            $this->renderer->render('@[tous] répète annulée', []),
        );
    }

    public function test_a_member_with_no_mention_row_reads_as_unknown(): void
    {
        // Only legacy messages and corrupt data get here: the rows are written with the message.
        self::assertSame(
            '<span class="chat-mention">@inconnu</span>',
            $this->renderer->render('@[' . self::ALICE . ']', []),
        );
    }

    public function test_an_unknown_member_reads_in_the_request_locale(): void
    {
        $renderer = new ChatMentionRenderer(CatalogueTranslator::in('en'));

        self::assertSame(
            '<span class="chat-mention">@unknown</span>',
            $renderer->render('@[' . self::ALICE . ']', []),
        );
    }

    public function test_a_plain_preview_reads_in_the_locale_it_is_given(): void
    {
        // A push is built for each recipient's locale, not for the request that sent the message.
        self::assertSame('@unknown', $this->renderer->renderPlain('@[' . self::ALICE . ']', [], 'en'));
        self::assertSame('@inconnu', $this->renderer->renderPlain('@[' . self::ALICE . ']', []));
    }

    public function test_a_uuid_in_capitals_resolves_to_the_same_member(): void
    {
        // The format is matched case-insensitively on both sides, so the lookup has to be too or the
        // same person written two ways would render as two different ones.
        self::assertSame(
            '<span class="chat-mention">@alice</span>',
            $this->renderer->render('@[' . mb_strtoupper(self::ALICE) . ']', [self::ALICE => 'alice']),
        );
    }

    public function test_it_renders_every_mention_in_a_message(): void
    {
        self::assertSame(
            '<span class="chat-mention">@alice</span> et <span class="chat-mention">@bob</span>',
            $this->renderer->render(
                '@[' . self::ALICE . '] et @[' . self::BOB . ']',
                [self::ALICE => 'alice', self::BOB => 'bob'],
            ),
        );
    }

    public function test_a_message_with_no_mention_is_shown_as_it_was_typed(): void
    {
        self::assertSame(
            "on répète &lt;b&gt;mardi&lt;/b&gt; &lt;3<br />\nà 20h",
            $this->renderer->render("on répète <b>mardi</b> <3\nà 20h", []),
        );
    }

    public function test_something_that_only_looks_like_a_mention_is_left_alone(): void
    {
        // A malformed id is text somebody typed, not a mention, and must not become a styled span.
        $content = 'écris à @[pas-un-uuid] ou @[] ou @alice';
        self::assertSame($content, $this->renderer->render($content, []));
    }

    public function test_an_entity_typed_by_a_member_is_no_mention(): void
    {
        $typed = 'écris &#64;[' . self::ALICE . ']';
        self::assertSame($typed, $this->renderer->renderPlain($typed, [self::ALICE => 'alice']));
    }
}
