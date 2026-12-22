<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\BandSpace;

use App\Service\Mail\BandSpace\BandSpaceInvitationNewUserEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class BandSpaceInvitationNewUserEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(BandSpaceInvitationNewUserEmail::class)
            ->send('to@example.com', 'john', 'The Rockers', 'https://www.musicall.com/register?invitation_token=abc', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'band-space-invitation-new-user');
        self::assertSame('Une invitation t\'attend pour rejoindre The Rockers 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            Rejoins le groupe sur MusicAll !

            Une invitation t'attend pour rejoindre un groupe ! 🎸

            Hey,
            john t'invite à rejoindre The Rockers sur MusicAll, la communauté des passionnés de musique.
            Pour accepter l'invitation, crée ton compte gratuitement, ça prend moins d'une minute !

            Créer mon compte et rejoindre le groupe (https://www.musicall.com/register?invitation_token=abc)

            ⚠️ Ce lien est valable 7 jours.
            Tu ne connais pas cette personne ? Ignore simplement cet email.

            À tout de suite ! 🎵

            L'équipe MusicAll

            Si le bouton ne fonctionne pas, copie ce lien dans ton navigateur : https://www.musicall.com/register?invitation_token=abc
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(BandSpaceInvitationNewUserEmail::class)
            ->send('to@example.com', 'john', 'The Rockers', 'https://www.musicall.com/register?invitation_token=abc', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'band-space-invitation-new-user');
        self::assertSame('You\'ve been invited to join The Rockers 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            Join the band on MusicAll!

            You've been invited to join a band! 🎸

            Hey,
            john has invited you to join The Rockers on MusicAll, the community for music lovers.
            To accept the invitation, create your free account. It takes less than a minute!

            Create my account and join the band (https://www.musicall.com/register?invitation_token=abc)

            ⚠️ This link is valid for 7 days.
            Don't know this person? Just ignore this email.

            See you shortly! 🎵

            The MusicAll team

            If the button doesn't work, copy this link into your browser: https://www.musicall.com/register?invitation_token=abc
            TEXT, $email->getTextBody());
    }

    public function test_what_a_member_typed_shows_as_text(): void
    {
        self::getContainer()->get(BandSpaceInvitationNewUserEmail::class)
            ->send('to@example.com', '<i>john</i>', 'Rock & <i>Roll</i>', 'https://www.musicall.com/register?invitation_token=abc', 'fr');

        $html = (string) $this->sentEmail()->getHtmlBody();
        self::assertStringContainsString('<strong>&lt;i&gt;john&lt;/i&gt;</strong>', $html);
        self::assertStringContainsString('<strong>Rock &amp; &lt;i&gt;Roll&lt;/i&gt;</strong>', $html);
    }
}
