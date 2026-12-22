<?php declare(strict_types=1);

namespace App\Tests\Integration\EventListener;

use App\Service\Mail\User\ResetPasswordEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;

/** The rules are in the unit test: this one holds the listener to run once the Twig template is rendered. */
class BrevoTemplateSyntaxListenerTest extends KernelTestCase
{
    public function test_a_tag_typed_by_a_user_is_split_in_the_rendered_email(): void
    {
        self::getContainer()->get(ResetPasswordEmail::class)
            ->send('to@example.com', '{{ contact.EMAIL }}', 'https://www.musicall.com/lost-password/abc', 'en');

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertStringContainsString("Hey {\u{200B}{ contact.EMAIL }},", (string) $email->getHtmlBody());
        self::assertStringContainsString("Hey {\u{200B}{ contact.EMAIL }},", (string) $email->getTextBody());
    }
}
