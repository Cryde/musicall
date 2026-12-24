<?php

declare(strict_types=1);

namespace App\Service\Html;

/**
 * A text somebody typed, as the HTML that shows it: every character escaped, every line break a `<br />`.
 *
 * For what is plain text, a comment or a message. What a rich text editor wrote is HTML already, and
 * goes through a sanitizer instead.
 */
final class TextToHtml
{
    public static function convert(string $text): string
    {
        // One kind of line break whatever was typed on: the clients read `<br />` then "\n".
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // The default flags on purpose: installed app builds decode `&#039;` and not `&apos;`.
        return nl2br(htmlspecialchars($text));
    }
}
