<?php declare(strict_types=1);

namespace App\Service\Message;

use App\Enum\Message\MessageReactionEmoji;

/**
 * One emoji a chat message can be reacted with, read from its key (#1477).
 *
 * The key stays ASCII, so it fits the column and the DELETE path as it is: one of the eight quick
 * picks keeps its slug, any other emoji is its code points in lowercase hex joined by `-`. The web
 * (assets/js/constants/chatReactions.js) and the Flutter app derive the same key byte for byte.
 *
 * Only the key is stored: the character is derived from it, so nothing typed by a user is ever kept.
 */
final readonly class ReactionEmoji
{
    /** Longest real emoji, 👩🏻‍❤️‍💋‍👨🏼, is a 54 character key. */
    private const int MAX_KEY_LENGTH = 64;

    /** No leading zero, so one emoji has one key and never two chips. */
    private const string KEY_PATTERN = '/^[1-9a-f][0-9a-f]{0,5}(?:-[1-9a-f][0-9a-f]{0,5})*\z/';

    private const string VARIATION_SELECTOR_16 = '-fe0f';

    // ICU's UProperty values: PHP defines no IntlChar::PROPERTY_EMOJI* constants. ICU rather than
    // PCRE's \p{...}, whose Unicode tables stop at 15 in our image where ICU knows 17.
    private const int EMOJI = 57;
    private const int EMOJI_PRESENTATION = 58;
    private const int EMOJI_COMPONENT = 61;
    private const int REGIONAL_INDICATOR = 62;
    private const int EXTENDED_PICTOGRAPHIC = 64;

    private const int COMBINING_KEYCAP = 0x20E3;

    private function __construct(
        public string $key,
        public string $character,
    ) {
    }

    /** Null for anything but exactly one emoji. */
    public static function fromKey(string $key): ?self
    {
        $quickPick = MessageReactionEmoji::tryFrom($key);
        if ($quickPick instanceof MessageReactionEmoji) {
            return self::fromQuickPick($quickPick);
        }

        // Shape and length first, so nothing longer than one emoji is ever decoded.
        if (strlen($key) > self::MAX_KEY_LENGTH || preg_match(self::KEY_PATTERN, $key) !== 1) {
            return null;
        }

        $quickPick = self::quickPickWithHexKey($key);
        if ($quickPick instanceof MessageReactionEmoji) {
            return self::fromQuickPick($quickPick);
        }

        $codePoints = self::codePointsOf($key);
        // Every code point before any string is built: one past U+10FFFF, or a surrogate, is no Emoji.
        if (!self::spellsOneEmoji($codePoints)) {
            return null;
        }

        $character = self::characterOf($codePoints);

        return grapheme_strlen($character) === 1 ? new self($key, $character) : null;
    }

    /** A key read back from the database, checked by fromKey() on its way in: decoded, not checked again. */
    public static function fromStoredKey(string $key): self
    {
        $quickPick = MessageReactionEmoji::tryFrom($key);

        return $quickPick instanceof MessageReactionEmoji
            ? self::fromQuickPick($quickPick)
            : new self($key, self::characterOf(self::codePointsOf($key)));
    }

    private static function fromQuickPick(MessageReactionEmoji $quickPick): self
    {
        return new self($quickPick->value, $quickPick->character());
    }

    /**
     * One emoji, one chip: a quick pick picked from the full picker lands on its slug, and so does a
     * quick pick sent without its U+FE0F (bare ❤).
     */
    private static function quickPickWithHexKey(string $key): ?MessageReactionEmoji
    {
        foreach (MessageReactionEmoji::cases() as $quickPick) {
            $hexKey = self::hexKeyOf($quickPick->character());
            if ($key === $hexKey || $key . self::VARIATION_SELECTOR_16 === $hexKey) {
                return $quickPick;
            }
        }

        return null;
    }

    private static function hexKeyOf(string $character): string
    {
        return implode('-', array_map(
            static fn (string $char): string => dechex((int) mb_ord($char, 'UTF-8')),
            mb_str_split($character, 1, 'UTF-8'),
        ));
    }

    /** @return non-empty-list<int> */
    private static function codePointsOf(string $key): array
    {
        return array_map(static fn (string $hex): int => (int) hexdec($hex), explode('-', $key));
    }

    /** @param list<int> $codePoints */
    private static function characterOf(array $codePoints): string
    {
        return implode('', array_map(static fn (int $codePoint): string => mb_chr($codePoint, 'UTF-8'), $codePoints));
    }

    /** @param non-empty-list<int> $codePoints */
    private static function spellsOneEmoji(array $codePoints): bool
    {
        $hasPictograph = false;
        $regionalIndicators = 0;
        foreach ($codePoints as $codePoint) {
            if (!self::has($codePoint, self::EMOJI) && !self::has($codePoint, self::EMOJI_COMPONENT)) {
                return false;
            }
            $hasPictograph = $hasPictograph || self::has($codePoint, self::EXTENDED_PICTOGRAPHIC);
            $regionalIndicators += self::has($codePoint, self::REGIONAL_INDICATOR) ? 1 : 0;
        }

        // A bare `1`, `#` or `*` is Emoji too: only a pictograph, a flag or a keycap is one on screen.
        // The keycap's base is itself an Emoji, which turns away a lone `fe0f-20e3`.
        $isKeycap = end($codePoints) === self::COMBINING_KEYCAP && self::has($codePoints[0], self::EMOJI);
        if (!$hasPictograph && $regionalIndicators === 0 && !$isKeycap) {
            return false;
        }

        // A lone 🇫 is a letter, not a flag.
        if ($regionalIndicators !== 0 && $regionalIndicators !== 2) {
            return false;
        }

        // A text-style ™ © ® sent bare needs its U+FE0F to draw as an emoji.
        if (count($codePoints) === 1) {
            return self::has($codePoints[0], self::EMOJI_PRESENTATION);
        }

        return true;
    }

    /** ICU answers null, not false, for a code point past U+10FFFF. */
    private static function has(int $codePoint, int $property): bool
    {
        return \IntlChar::hasBinaryProperty($codePoint, $property) === true;
    }
}
