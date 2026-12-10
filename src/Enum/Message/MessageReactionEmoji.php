<?php declare(strict_types=1);

namespace App\Enum\Message;

/**
 * The eight quick picks of a chat reaction (#968): the one-tap row, before the full picker (#1477).
 *
 * A message takes any single emoji now, see ReactionEmoji, but these keep their slug, so their rows
 * and the installed apps that only know the slugs stay valid. A slug keeps the column plain ascii
 * and a multi-byte emoji out of the URL the remove endpoint takes it in.
 *
 * Declaration order still breaks a tie between chips that appeared at the same time, which is how
 * every message older than #1477 keeps the order it had.
 *
 * Kept in step with assets/js/constants/chatReactions.js by
 * tests/Unit/Enum/Message/ChatReactionPaletteTest.php, which fails if either side drifts.
 */
enum MessageReactionEmoji: string
{
    case ThumbsUp = 'thumbs_up';
    case ThumbsDown = 'thumbs_down';
    case Heart = 'heart';
    case Laugh = 'laugh';
    case Party = 'party';
    case Fire = 'fire';
    case Guitar = 'guitar';
    case Check = 'check';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /** Presentation only: the API hands it out, nothing stores it or matches on it. */
    public function character(): string
    {
        return match ($this) {
            self::ThumbsUp => '👍',
            self::ThumbsDown => '👎',
            self::Heart => '❤️',
            self::Laugh => '😂',
            self::Party => '🎉',
            self::Fire => '🔥',
            self::Guitar => '🎸',
            self::Check => '✅',
        };
    }
}
