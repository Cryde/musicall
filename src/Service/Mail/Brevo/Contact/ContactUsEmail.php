<?php declare(strict_types=1);

namespace App\Service\Mail\Brevo\Contact;

use App\Service\Html\TextToHtml;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\RemoteTemplateEmail;
use Symfony\Component\Mime\Address;

class ContactUsEmail
{
    // Sent to the team, and the admin side stays French (#1199): one template, no recipient locale.
    private const TEMPLATE_ID = '3';

    public function __construct(
        private readonly string          $email,
        private readonly MailerInterface $mailer,
    ) {
    }

    public function send(string $name, string $emailAddress, string $message): void
    {
        $email = new RemoteTemplateEmail()
            ->from(new Address('no-reply@musicall.com', 'MusicAll'))
            ->to($this->email)
            ->template(self::TEMPLATE_ID, [
                'name'    => $name,
                'email'   => $emailAddress,
                // The template prints it as HTML.
                'message' => TextToHtml::convert($message),
            ]);
        $this->mailer->send($email);
    }
}
