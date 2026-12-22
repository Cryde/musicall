<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\User;

use App\Service\Mail\User\EmailVerificationCodeEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class EmailVerificationCodeEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(EmailVerificationCodeEmail::class)->send('to@example.com', 'jane', '012345', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-confirm-email');
        self::assertSame('012345 : ton code de confirmation MusicAll 🎵', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            ⏱️ Valable 15 minutes, ne le partage pas

            Hello jane

            Voici ton code de confirmation :

            012345

            ⏱️ Ce code expire dans 15 minutes.
            Pour confirmer ton inscription, entre simplement ce code sur le site ou dans l'application. Tu peux le copier-coller directement.

            Tu n'as pas créé de compte sur MusicAll ? Ignore cet email, aucune action ne sera effectuée.

            À tout de suite ! 🎵

            L'équipe MusicAll
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(EmailVerificationCodeEmail::class)->send('to@example.com', 'jane', '012345', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-confirm-email');
        self::assertSame('012345: your MusicAll confirmation code 🎵', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            ⏱️ Valid for 15 minutes, don't share it

            Hello jane

            Here is your confirmation code:

            012345

            ⏱️ This code expires in 15 minutes.
            To confirm your sign-up, just enter this code on the website or in the app. You can copy and paste it.

            Didn't create a MusicAll account? Ignore this email, nothing will happen.

            See you shortly! 🎵

            The MusicAll team
            TEXT, $email->getTextBody());
    }
}
