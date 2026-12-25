<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\User;

use App\Service\Mail\User\UsernameChangedEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class UsernameChangedEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(UsernameChangedEmail::class)
            ->send('to@example.com', 'jane', 'jane_doe', new \DateTimeImmutable('2026-10-17 21:05'), 'fr');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane_doe')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-username-changed');
        self::assertSame('Ton nom d\'utilisateur a été modifié : jane → jane_doe', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            jane → jane_doe

            Hey jane_doe,

            C'est noté ! Ton nom d'utilisateur est passé de jane à jane_doe le 17/10/2026 à 21:05.

            🚨 Tu n'es pas à l'origine de ce changement ? Contacte-nous immédiatement via contact@musicall.com ou sécurise ton compte en modifiant ton mot de passe.

            À bientôt ! 🎵

            L'équipe MusicAll
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(UsernameChangedEmail::class)
            ->send('to@example.com', 'jane', 'jane_doe', new \DateTimeImmutable('2026-10-17 21:05'), 'en');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane_doe')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'user-username-changed');
        self::assertSame('Your username has been changed: jane to jane_doe', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            jane is now jane_doe

            Hey jane_doe,

            All set! Your username changed from jane to jane_doe on 17/10/2026 at 21:05.

            🚨 Didn't make this change? Contact us right away at contact@musicall.com or secure your account by changing your password.

            See you soon! 🎵

            The MusicAll team
            TEXT, $email->getTextBody());
    }

    public function test_what_a_member_typed_shows_as_text(): void
    {
        self::getContainer()->get(UsernameChangedEmail::class)
            ->send('to@example.com', '<i>jane</i>', '<i>jane_doe</i>', new \DateTimeImmutable('2026-10-17 21:05'), 'fr');

        $html = (string) $this->sentEmail()->getHtmlBody();
        self::assertStringContainsString('<strong>&lt;i&gt;jane&lt;/i&gt;</strong>', $html);
        self::assertStringContainsString('<strong>&lt;i&gt;jane_doe&lt;/i&gt;</strong>', $html);
    }
}
