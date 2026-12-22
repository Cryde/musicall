<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\BandSpace;

use App\Service\Mail\BandSpace\BandSpaceInvitationExistingUserEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class BandSpaceInvitationExistingUserEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(BandSpaceInvitationExistingUserEmail::class)
            ->send('to@example.com', 'jane', 'john', 'The Rockers', 'https://www.musicall.com/band/invitation/abc', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'band-space-invitation-existing-user');
        self::assertSame('Une invitation t\'attend pour rejoindre The Rockers 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            john t'invite dans son groupe !

            Une invitation t'attend pour rejoindre un groupe ! 🎸

            Hey jane,
            john t'invite à rejoindre The Rockers sur MusicAll. Accepte l'invitation pour accéder à l'espace collaboratif du groupe !

            Rejoindre le groupe (https://www.musicall.com/band/invitation/abc)

            ⚠️ Ce lien est valable 7 jours.
            Tu ne connais pas cette personne ? Ignore simplement cet email, rien ne changera sur ton compte.

            À tout de suite ! 🎵

            L'équipe MusicAll

            Si le bouton ne fonctionne pas, copie ce lien dans ton navigateur : https://www.musicall.com/band/invitation/abc
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(BandSpaceInvitationExistingUserEmail::class)
            ->send('to@example.com', 'jane', 'john', 'The Rockers', 'https://www.musicall.com/band/invitation/abc', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'band-space-invitation-existing-user');
        self::assertSame('You\'ve been invited to join The Rockers 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            john has invited you to their band!

            You've been invited to join a band! 🎸

            Hey jane,
            john has invited you to join The Rockers on MusicAll. Accept the invitation to access its Band Space!

            Join the band (https://www.musicall.com/band/invitation/abc)

            ⚠️ This link is valid for 7 days.
            Don't know this person? Just ignore this email, nothing will change on your account.

            See you shortly! 🎵

            The MusicAll team

            If the button doesn't work, copy this link into your browser: https://www.musicall.com/band/invitation/abc
            TEXT, $email->getTextBody());
    }

    public function test_what_a_member_typed_shows_as_text(): void
    {
        self::getContainer()->get(BandSpaceInvitationExistingUserEmail::class)
            ->send('to@example.com', 'jane', '<i>john</i>', 'Rock & <i>Roll</i>', 'https://www.musicall.com/band/invitation/abc', 'fr');

        $html = (string) $this->sentEmail()->getHtmlBody();
        self::assertStringContainsString('<strong>&lt;i&gt;john&lt;/i&gt;</strong>', $html);
        self::assertStringContainsString('<strong>Rock &amp; &lt;i&gt;Roll&lt;/i&gt;</strong>', $html);
    }
}
