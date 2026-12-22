<?php declare(strict_types=1);

namespace App\Service\Mail;

use Symfony\Component\Mime\HtmlToTextConverter\DefaultHtmlToTextConverter;
use Symfony\Component\Mime\HtmlToTextConverter\HtmlToTextConverterInterface;

/**
 * The text version of an email, from its HTML. Symfony's converter only removes the tags, which leaves the
 * indentation of the nested tables and the invisible blanks of the layout.
 */
readonly class EmailTextConverter implements HtmlToTextConverterInterface
{
    private const string BLANKS = '/[\h\x{00AD}\x{200C}]+/u';

    public function convert(string $html, string $charset): string
    {
        $text = new DefaultHtmlToTextConverter()->convert($html, $charset);

        return trim((string) preg_replace([self::BLANKS, '/ ?\n ?/', '/\n{3,}/'], [' ', "\n", "\n\n"], $text));
    }
}
