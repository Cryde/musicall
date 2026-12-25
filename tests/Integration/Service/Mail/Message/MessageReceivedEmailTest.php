<?php declare(strict_types=1);

namespace App\Tests\Integration\Service\Mail\Message;

use App\Service\Mail\Message\MessageReceivedEmail;
use App\Tests\Integration\Service\Mail\EmailTestCase;
use Symfony\Component\Mime\Address;

class MessageReceivedEmailTest extends EmailTestCase
{
    public function test_the_french_email(): void
    {
        self::getContainer()->get(MessageReceivedEmail::class)
            ->send('to@example.com', 'jane', 'john', 'https://www.musicall.com/messages/thread-id', 'fr', 'thread-id', 'recipient-id');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'message');
        self::assertSame('john t\'a envoyé un message 💬', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="fr"');
        self::assertSame(<<<'TEXT'
            Découvre son message maintenant

            Hey jane

            john t'a envoyé un message sur MusicAll.

            Lire le message (https://www.musicall.com/messages/thread-id)

            À bientôt ! 🎵

            L'équipe MusicAll

            Tu ne veux plus recevoir ces emails ? Désactive « Nouveau message » dans tes paramètres de notification (http://localhost/user/settings/notifications).
            TEXT, $email->getTextBody());
    }

    public function test_the_english_email(): void
    {
        self::getContainer()->get(MessageReceivedEmail::class)
            ->send('to@example.com', 'jane', 'john', 'https://www.musicall.com/messages/thread-id', 'en', 'thread-id', 'recipient-id');

        $email = $this->sentEmail();
        self::assertEquals([new Address('to@example.com', 'jane')], $email->getTo());
        self::assertEmailHeaderSame($email, 'X-Tag', 'message');
        self::assertSame('john sent you a message 💬', $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'lang="en"');
        self::assertSame(<<<'TEXT'
            Read their message now

            Hey jane

            john sent you a message on MusicAll.

            Read the message (https://www.musicall.com/messages/thread-id)

            See you soon! 🎵

            The MusicAll team

            Don't want these emails any more? Turn off "New message" in your notification settings (http://localhost/user/settings/notifications).
            TEXT, $email->getTextBody());
    }

    public function test_what_a_member_typed_shows_as_text(): void
    {
        self::getContainer()->get(MessageReceivedEmail::class)
            ->send('to@example.com', 'jane', '<i>john</i>', 'https://www.musicall.com/messages/thread-id', 'fr', 'thread-id', 'recipient-id');

        $html = (string) $this->sentEmail()->getHtmlBody();
        self::assertStringContainsString('<strong>&lt;i&gt;john&lt;/i&gt;</strong>', $html);
    }
}
