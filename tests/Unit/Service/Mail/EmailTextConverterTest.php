<?php declare(strict_types=1);

namespace App\Tests\Unit\Service\Mail;

use App\Service\Mail\EmailTextConverter;
use PHPUnit\Framework\TestCase;

class EmailTextConverterTest extends TestCase
{
    public function test_it_keeps_the_words_and_drops_the_markup_the_indentation_and_the_invisible_blanks(): void
    {
        $html = <<<'HTML'
            <html>
            <head><title>Not in the body</title><style>p { margin: 0; }</style></head>
            <body>
                <table><tr><td>Preview&zwnj; &nbsp; &shy;&zwnj; &nbsp; &shy;</td></tr></table>


                <table>
                    <tr><td>
                        <p>Hey Zo&eacute; &amp; L&#039;&eacute;quipe,</p>
                        <p>Un   lien <strong>utile</strong>&nbsp;: https://www.musicall.com/a?b=1&amp;c=2</p>
                    </td></tr>
                    <tr><td>&shy;</td></tr>
                </table>
                <p>🎵</p>
            </body>
            </html>
            HTML;

        self::assertSame(<<<'TEXT'
            Preview

            Hey Zoé & L'équipe,
            Un lien utile : https://www.musicall.com/a?b=1&c=2

            🎵
            TEXT, new EmailTextConverter()->convert($html, 'utf-8'));
    }

    public function test_it_keeps_where_the_links_go(): void
    {
        $html = <<<'HTML'
            <a class="button" href="https://www.musicall.com/a?b=1&amp;c=2" target="_blank">Lire le <b>message</b></a>
            <a href="https://www.musicall.com/user/settings">tes paramètres</a>,
            <a href="mailto:contact@musicall.com">contact@musicall.com</a>
            HTML;

        self::assertSame(<<<'TEXT'
            Lire le message (https://www.musicall.com/a?b=1&c=2)
            tes paramètres (https://www.musicall.com/user/settings),
            contact@musicall.com
            TEXT, new EmailTextConverter()->convert($html, 'utf-8'));
    }

    public function test_an_email_without_words_has_an_empty_text(): void
    {
        self::assertSame('', new EmailTextConverter()->convert("<table>\n <tr><td>&nbsp;</td></tr>\n</table>", 'utf-8'));
    }
}
