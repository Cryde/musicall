<?php declare(strict_types=1);

namespace App\Service\Mail;

use Symfony\Component\Mime\HtmlToTextConverter\DefaultHtmlToTextConverter;
use Symfony\Component\Mime\HtmlToTextConverter\HtmlToTextConverterInterface;

/**
 * The text version of an email, from its HTML. Symfony's converter only removes the tags, which leaves the
 * indentation of the nested tables and the invisible blanks of the layout, and loses where the links go.
 */
readonly class EmailTextConverter implements HtmlToTextConverterInterface
{
    private const string LINK = '~<a\b[^>]*\bhref="(https?://[^"]+)"[^>]*>(.*?)</a>~s';
    private const string BLANKS = '/[\h\x{00AD}\x{200C}]+/u';

    public function convert(string $html, string $charset): string
    {
        $htmlWithLinkTargets = (string) preg_replace(self::LINK, '$2 ($1)', $html);
        $text = new DefaultHtmlToTextConverter()->convert($htmlWithLinkTargets, $charset);

        return trim((string) preg_replace([self::BLANKS, '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $text));
    }
}
