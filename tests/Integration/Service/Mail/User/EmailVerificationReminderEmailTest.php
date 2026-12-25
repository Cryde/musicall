<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\User;

use App\Service\Mail\User\EmailVerificationReminderEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class EmailVerificationReminderEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(EmailVerificationReminderEmail::class)
            ->send('to@example.com', 'jane', '012345', 'https://www.musicall.com/verify-email?email=to%40example.com&x=1', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-reminder-confirm-email');
        self::assertSame('Tu y es presque, jane ! 🎵', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            Ton code de confirmation t'attend ⏱️

            Toujours là, jane ? 👋

            Tu as commencé ton inscription sur MusicAll mais ton adresse email n'est pas encore confirmée.

            Entre ce code pour activer ton compte :

            012345

            Valider mon compte (https://www.musicall.com/verify-email?email=to%40example.com&x=1)

            ⏱️ Ce code expire dans 15 minutes.
            Le bouton ci-dessus t'envoie un nouveau code, qui remplace celui-ci.

            Une fois ton adresse confirmée, tu pourras :
            🎤 Compléter ton profil et te présenter
            🔍 Explorer les annonces de musiciens
            🎵 Partager tes découvertes musicales

            On t'attend ! 🎸

            L'équipe MusicAll

            Si le bouton ne fonctionne pas, copie ce lien dans ton navigateur : https://www.musicall.com/verify-email?email=to%40example.com&x=1
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(EmailVerificationReminderEmail::class)
            ->send('to@example.com', 'jane', '012345', 'https://www.musicall.com/verify-email?email=to%40example.com&x=1', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-reminder-confirm-email');
        self::assertSame('You\'re almost there, jane! 🎵', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            Your confirmation code is waiting ⏱️

            Still keen, jane? 👋

            You started signing up to MusicAll but your email address is not confirmed yet.

            Enter this code to activate your account:

            012345

            Confirm my account (https://www.musicall.com/verify-email?email=to%40example.com&x=1)

            ⏱️ This code expires in 15 minutes.
            The button above sends you a new code, which replaces this one.

            Once your address is confirmed, you can:
            🎤 Complete your profile and introduce yourself
            🔍 Browse musician ads
            🎵 Share your music discoveries

            We're waiting for you! 🎸

            The MusicAll team

            If the button doesn't work, copy this link into your browser: https://www.musicall.com/verify-email?email=to%40example.com&x=1
            TEXT, $email->getTextBody());
    }
}
