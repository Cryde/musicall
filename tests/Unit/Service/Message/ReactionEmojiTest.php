<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Message;

use App\Enum\Message\MessageReactionEmoji;
use App\Service\Message\ReactionEmoji;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The key table is shared with assets/js/constants/chatReactions.test.js and the Flutter app's own
 * suite: the three must derive the same key byte for byte.
 */
class ReactionEmojiTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function keyTable(): iterable
    {
        yield 'piano' => ['🎹', '1f3b9'];
        yield 'skin tone' => ['👍🏽', '1f44d-1f3fd'];
        yield 'flag' => ['🇫🇷', '1f1eb-1f1f7'];
        yield 'zwj sequence' => ['🏴‍☠️', '1f3f4-200d-2620-fe0f'];
        yield 'keycap' => ['1️⃣', '31-fe0f-20e3'];
        yield 'tag sequence' => ['🏴󠁧󠁢󠁳󠁣󠁴󠁿', '1f3f4-e0067-e0062-e0073-e0063-e0074-e007f'];
    }

    #[DataProvider('keyTable')]
    public function test_a_hex_key_reads_back_as_its_emoji(string $character, string $key): void
    {
        $emoji = ReactionEmoji::fromKey($key);

        $this->assertNotNull($emoji);
        $this->assertSame($key, $emoji->key);
        $this->assertSame($character, $emoji->character);
    }

    public function test_every_quick_pick_keeps_its_slug_and_character(): void
    {
        foreach (MessageReactionEmoji::cases() as $quickPick) {
            $emoji = ReactionEmoji::fromKey($quickPick->value);

            $this->assertNotNull($emoji);
            $this->assertSame($quickPick->value, $emoji->key);
            $this->assertSame($quickPick->character(), $emoji->character);
        }
    }

    /** @return iterable<string, array{string, MessageReactionEmoji}> */
    public static function quickPicksByHexKey(): iterable
    {
        yield '👍' => ['1f44d', MessageReactionEmoji::ThumbsUp];
        yield '👎' => ['1f44e', MessageReactionEmoji::ThumbsDown];
        yield '❤️ qualified' => ['2764-fe0f', MessageReactionEmoji::Heart];
        yield '❤ unqualified' => ['2764', MessageReactionEmoji::Heart];
        yield '😂' => ['1f602', MessageReactionEmoji::Laugh];
        yield '🎉' => ['1f389', MessageReactionEmoji::Party];
        yield '🔥' => ['1f525', MessageReactionEmoji::Fire];
        yield '🎸' => ['1f3b8', MessageReactionEmoji::Guitar];
        yield '✅' => ['2705', MessageReactionEmoji::Check];
    }

    #[DataProvider('quickPicksByHexKey')]
    public function test_the_hex_key_of_a_quick_pick_lands_on_its_slug(string $key, MessageReactionEmoji $quickPick): void
    {
        $emoji = ReactionEmoji::fromKey($key);

        $this->assertNotNull($emoji);
        $this->assertSame($quickPick->value, $emoji->key);
        $this->assertSame($quickPick->character(), $emoji->character);
    }

    /** @return iterable<string, array{string}> */
    public static function acceptedEmojis(): iterable
    {
        foreach (['🎹', '❤️', '👍🏽', '🇫🇷', '🏴‍☠️', '1️⃣', '#️⃣', '👩🏻‍❤️‍💋‍👨🏼', '🏴󠁧󠁢󠁳󠁣󠁴󠁿', '🫩', '©️', '™️'] as $character) {
            yield $character => [$character];
        }
    }

    #[DataProvider('acceptedEmojis')]
    public function test_one_emoji_is_accepted(string $character): void
    {
        $this->assertNotNull(ReactionEmoji::fromKey(self::keyOf($character)));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedCharacters(): iterable
    {
        yield 'a digit' => ['1'];
        yield 'a hash' => ['#'];
        yield 'a star' => ['*'];
        yield 'a letter' => ['é'];
        yield 'two letters' => ['ab'];
        yield 'two emojis' => ['🎹🎹'];
        yield 'a bare trademark' => ['™'];
        yield 'a lone regional indicator' => ['🇫'];
        yield 'a lone skin tone' => ['🏽'];
        yield 'a lone zero width joiner' => ["\u{200D}"];
        yield 'a lone variation selector' => ["\u{FE0F}"];
        yield 'a lone keycap' => ["\u{20E3}"];
        yield 'a keycap with no base' => ["\u{FE0F}\u{20E3}"];
        yield 'a trailing space' => ['👍 '];
    }

    #[DataProvider('refusedCharacters')]
    public function test_anything_but_one_emoji_is_refused(string $character): void
    {
        $this->assertNull(ReactionEmoji::fromKey(self::keyOf($character)));
    }

    /** @return iterable<string, array{string}> */
    public static function malformedKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'an unknown slug' => ['banana'];
        yield 'upper case' => ['1F3B9'];
        yield 'a leading zero' => ['01f3b9'];
        yield 'seven digits' => ['1000000'];
        yield 'past the last code point' => ['110000'];
        yield 'a surrogate' => ['d83c'];
        yield 'a trailing dash' => ['1f3b9-'];
        yield 'a trailing newline' => ["1f3b9\n"];
        yield 'a null byte' => ["1f3b9\0"];
        yield 'the character itself' => ['🎹'];
    }

    #[DataProvider('malformedKeys')]
    public function test_a_malformed_key_is_refused(string $key): void
    {
        $this->assertNull(ReactionEmoji::fromKey($key));
    }

    /**
     * A black flag followed by eleven tag characters is one grapheme of Emoji_Component code points,
     * so the decoding rules alone would take it: only the cap on the raw key turns it away.
     */
    public function test_the_length_cap_applies_before_decoding(): void
    {
        $tagFlag = '1f3f4-' . str_repeat('e0061-', 10) . 'e007f';
        $this->assertSame(71, strlen($tagFlag));

        $this->assertNull(ReactionEmoji::fromKey($tagFlag));
    }

    #[DataProvider('keyTable')]
    public function test_a_stored_key_is_decoded(string $character, string $key): void
    {
        $emoji = ReactionEmoji::fromStoredKey($key);

        $this->assertSame($key, $emoji->key);
        $this->assertSame($character, $emoji->character);
    }

    public function test_a_stored_slug_is_its_quick_pick(): void
    {
        $this->assertSame('❤️', ReactionEmoji::fromStoredKey('heart')->character);
    }

    private static function keyOf(string $character): string
    {
        return implode('-', array_map(
            static fn (string $char): string => dechex((int) mb_ord($char, 'UTF-8')),
            mb_str_split($character, 1, 'UTF-8'),
        ));
    }
}
