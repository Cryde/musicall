<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\User;

use App\Service\Mail\User\InactivityReminderEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class InactivityReminderEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(InactivityReminderEmail::class)->send('to@example.com', 'jane', 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-reminder-inactivity');
        self::assertSame('Tu nous manques, jane ! 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            La communauté t'attend

            Hey jane, ça fait un bail ! 👋

            La communauté MusicAll continue de grandir et il s'en passe des choses par ici !
            🎤 De nouveaux musiciens ont rejoint la communauté près de chez toi
            🎵 Des découvertes musicales ont été partagées
            📚 Des cours t'attendent pour progresser
            Reviens faire un tour, on sera contents de te revoir !

            Redécouvrir MusicAll (http://localhost/)

            À très vite ! 🎵

            L'équipe MusicAll

            Tu ne veux plus recevoir ces emails ? Désactive « Rappels d'activité » dans tes paramètres de notification (http://localhost/user/settings/notifications).
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(InactivityReminderEmail::class)->send('to@example.com', 'jane', 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-reminder-inactivity');
        self::assertSame('We miss you, jane! 🎸', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            The community is waiting for you

            Hey jane, it's been a while! 👋

            The MusicAll community keeps growing and there's a lot going on!
            🎤 New musicians have joined the community near you
            🎵 Music discoveries have been shared
            📚 Lessons are waiting to help you improve
            Come back for a look, we'd love to see you again!

            Rediscover MusicAll (http://localhost/en)

            See you soon! 🎵

            The MusicAll team

            Don't want these emails any more? Turn off "Activity reminders" in your notification settings (http://localhost/user/settings/notifications).
            TEXT, $email->getTextBody());
    }
}
