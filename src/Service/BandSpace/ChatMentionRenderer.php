<?php

declare(strict_types=1);

namespace App\Service\BandSpace;

use App\Service\Html\TextToHtml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Turns the stored `@[uuid]` tokens of a chat message into something a browser can show (#964).
 *
 * The clients put the result in the page without escaping it, so the order is its safety: what the
 * sender typed is escaped first, and the only markup added to it is the span below, around a username
 * that is escaped too.
 */
readonly class ChatMentionRenderer
{
    /** What `@[tous]` prints. The token is defined once, in ChatMentionResolver. */
    private const string EVERYONE_LABEL = 'tous';

    /** Somebody the message named who has no mention row: only legacy messages and corrupt data. */
    private const string UNKNOWN_KEY = 'band_space.chat.mention_unknown';

    private const string TOKEN_PATTERN = '/@\[([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|tous)\]/i';

    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param string                $content       as it is stored, so as it was typed
     * @param array<string, string> $usernamesById the names this message's mention rows resolve to,
     *                                             lower-cased ids, from MessageMentionRepository
     */
    public function render(string $content, array $usernamesById): string
    {
        return $this->replaceTokens(
            TextToHtml::convert($content),
            fn (string $label): string => $this->span($label),
            $usernamesById,
            null,
        );
    }

    /**
     * The same tokens as plain text, for a preview that is never rendered as HTML (#994).
     *
     * The inbox lists a channel beside direct messages and builds its one-line preview from the
     * stored content, so without this a message naming somebody reads there as `@[3f2a...]`. Sharing
     * the pattern with render() is the whole point: a second copy of it would drift.
     *
     * @param array<string, string> $usernamesById
     * @param string|null           $locale        the reader's when it is not the request's (a push recipient)
     */
    public function renderPlain(string $content, array $usernamesById, ?string $locale = null): string
    {
        return $this->replaceTokens(
            $content,
            static fn (string $label): string => '@' . $label,
            $usernamesById,
            $locale,
        );
    }

    /**
     * @param callable(string): string $format  what one resolved label prints as
     * @param array<string, string>    $usernamesById
     */
    private function replaceTokens(string $content, callable $format, array $usernamesById, ?string $locale): string
    {
        $rendered = preg_replace_callback(
            self::TOKEN_PATTERN,
            fn (array $matches): string => $format($this->labelFor($matches[1], $usernamesById, $locale)),
            $content,
        );

        // preg_replace_callback returns null only on a backtrack limit or bad UTF-8. Showing the
        // message with its raw tokens beats showing nothing at all.
        return $rendered ?? $content;
    }

    /**
     * @param array<string, string> $usernamesById
     */
    private function labelFor(string $token, array $usernamesById, ?string $locale): string
    {
        if (mb_strtolower($token) === self::EVERYONE_LABEL) {
            return self::EVERYONE_LABEL;
        }

        return $usernamesById[mb_strtolower($token)] ?? $this->translator->trans(self::UNKNOWN_KEY, [], null, $locale);
    }

    private function span(string $label): string
    {
        return '<span class="chat-mention">@'
            . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '</span>';
    }
}
