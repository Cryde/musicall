<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\Contact;

use App\Service\Mail\Contact\ContactUsEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;

class ContactUsEmailTest extends EmailTestCase
{
    /** The team reads French, whatever the language of the page the form was sent from. */
    public function test_the_email_to_the_team_shows_what_was_typed_as_text(): void
    {
        self::getContainer()->get('translator')->setLocale('en');

        self::getContainer()->get(ContactUsEmail::class)
            ->send('Jane <b>Doe</b>', 'jane@example.com', "Bonjour,\nun <b>souci</b> & une question.");

        $email = $this->sentEmail();
        self::assertEmailAddressContains($email, 'To', $_ENV['MAIL_CONTACT_EMAIL']);
        self::assertEmailHeaderSame($email, 'X-Tag', 'contact');
        self::assertSame('[ADMIN] Contact reçu depuis MusicAll', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertStringContainsString("Bonjour,<br />\nun &lt;b&gt;souci&lt;/b&gt; &amp; une question.", (string) $email->getHtmlBody());
        self::assertSame(<<<'TEXT'
            De Jane <b>Doe</b>

            Contact reçu depuis MusicAll

            Nom : Jane <b>Doe</b>
            Email : jane@example.com
            Message :
            Bonjour,
            un <b>souci</b> & une question.

            L'équipe MusicAll
            TEXT, $email->getTextBody());
    }
}
