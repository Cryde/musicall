<?php declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\BrevoTemplateSyntaxListener;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\RemoteTemplate;
use Symfony\Component\Mailer\RemoteTemplateEmail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

class BrevoTemplateSyntaxListenerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function contents(): iterable
    {
        yield 'a variable' => ['The {{ contact.EMAIL }}', "The {\u{200B}{ contact.EMAIL }}"];
        yield 'an unclosed variable, which Brevo would refuse to send' => ['The {{ Rockers', "The {\u{200B}{ Rockers"];
        yield 'a block' => ['{% if 1 %}yes{% endif %}', "{\u{200B}% if 1 %}yes{\u{200B}% endif %}"];
        yield 'a comment' => ['{# hidden #}', "{\u{200B}# hidden #}"];
        yield 'more braces than a tag needs' => ['{{{ Rockers }}}', "{\u{200B}{\u{200B}{ Rockers }}}"];
        yield 'a single brace' => ['p { margin: 0; } The {Rockers} 🎸', 'p { margin: 0; } The {Rockers} 🎸'];
    }

    #[DataProvider('contents')]
    public function test_brevo_finds_no_tag_in_the_subject_the_text_or_the_html(string $content, string $sent): void
    {
        $email = new Email()->subject($content)->text($content)->html($content);

        $this->send($email);

        self::assertSame([$sent, $sent, $sent], [$email->getSubject(), $email->getTextBody(), $email->getHtmlBody()]);
    }

    public function test_an_email_on_a_brevo_template_is_left_alone(): void
    {
        $email = new RemoteTemplateEmail()->template('4', ['username' => '{{ jane']);

        $this->send($email);

        self::assertEquals(new RemoteTemplate('4', ['username' => '{{ jane']), $email->getRemoteTemplate());
        self::assertSame([null, null, null], [$email->getSubject(), $email->getTextBody(), $email->getHtmlBody()]);
    }

    public function test_a_raw_message_is_left_alone(): void
    {
        $message = new RawMessage('{{ raw');

        $this->send($message);

        self::assertSame('{{ raw', $message->toString());
    }

    private function send(RawMessage $message): void
    {
        $envelope = new Envelope(new Address('no-reply@musicall.com'), [new Address('to@example.com')]);
        new BrevoTemplateSyntaxListener()(new MessageEvent($message, $envelope, 'brevo+api://default'));
    }
}
