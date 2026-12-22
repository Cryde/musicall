<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\BandSpace;

use App\Service\Mail\BandSpace\AgendaAvailabilityReminderEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class AgendaAvailabilityReminderEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(AgendaAvailabilityReminderEmail::class)
            ->send('to@example.com', 'jane', 'john', 'The Rockers', 'Concert au Bota', 'mardi 15 janvier 2030 à 21:00', 'https://www.musicall.com/band/1/agenda?entry=2&occurrence=2030-01-15', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'band-space-agenda-reminder');
        self::assertSame('john te demande si tu es disponible', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            Concert au Bota, mardi 15 janvier 2030 à 21:00

            Es-tu disponible ? 🗓️

            Hey jane,
            john attend ta réponse dans The Rockers :

            Concert au Bota
            mardi 15 janvier 2030 à 21:00

            Dis à ton groupe si tu es disponible à cette date.

            Répondre dans l'agenda (https://www.musicall.com/band/1/agenda?entry=2&occurrence=2030-01-15)

            À tout de suite ! 🎵

            L'équipe MusicAll

            Si le bouton ne fonctionne pas, copie ce lien dans ton navigateur : https://www.musicall.com/band/1/agenda?entry=2&occurrence=2030-01-15

            Tu ne veux plus recevoir ces emails ? Désactive « Agenda : rappel de disponibilité » dans tes paramètres de notification (http://localhost/user/settings/notifications).
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(AgendaAvailabilityReminderEmail::class)
            ->send('to@example.com', 'jane', 'john', 'The Rockers', 'Concert au Bota', 'Tuesday, January 15, 2030 at 9:00 PM', 'https://www.musicall.com/band/1/agenda?entry=2&occurrence=2030-01-15', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'band-space-agenda-reminder');
        self::assertSame('john is asking whether you are free', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            Concert au Bota, Tuesday, January 15, 2030 at 9:00 PM

            Are you free? 🗓️

            Hey jane,
            john is waiting for your answer in The Rockers:

            Concert au Bota
            Tuesday, January 15, 2030 at 9:00 PM

            Let your band know whether you are free on that date.

            Answer in the calendar (https://www.musicall.com/band/1/agenda?entry=2&occurrence=2030-01-15)

            See you soon! 🎵

            The MusicAll team

            If the button doesn't work, copy this link into your browser: https://www.musicall.com/band/1/agenda?entry=2&occurrence=2030-01-15

            Don't want these emails any more? Turn off "Calendar: availability reminder" in your notification settings (http://localhost/user/settings/notifications).
            TEXT, $email->getTextBody());
    }

    public function test_what_a_member_typed_shows_as_text(): void
    {
        self::getContainer()->get(AgendaAvailabilityReminderEmail::class)
            ->send('to@example.com', 'jane', '<i>john</i>', 'Rock & <i>Roll</i>', 'Concert <i>au</i> Bota', 'mardi 15 janvier 2030 à 21:00', 'https://www.musicall.com/band/1/agenda', 'fr');

        $html = (string) $this->sentEmail()->getHtmlBody();
        self::assertStringContainsString('<strong>&lt;i&gt;john&lt;/i&gt;</strong>', $html);
        self::assertStringContainsString('<strong>Rock &amp; &lt;i&gt;Roll&lt;/i&gt;</strong>', $html);
        self::assertStringContainsString('<strong>Concert &lt;i&gt;au&lt;/i&gt; Bota</strong>', $html);
    }
}
