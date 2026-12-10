<?php

declare(strict_types=1);

namespace App\Service\Mail\Brevo\User;

use App\Service\Mail\Brevo\BrevoTemplateId;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\RemoteTemplateEmail;
use Symfony\Component\Mime\Address;

class EmailVerificationReminderEmail
{
    private const array TEMPLATE_IDS = ['fr' => '11', 'en' => '21'];

    public function __construct(private readonly MailerInterface $mailer)
    {
    }

    public function send(
        string $recipientEmail,
        string $username,
        string $code,
        string $verificationUrl,
        string $locale,
    ): void {
        $email = new RemoteTemplateEmail()
            ->from(new Address('no-reply@musicall.com', 'MusicAll'))
            ->to(new Address($recipientEmail, $username))
            ->template(BrevoTemplateId::forLocale(self::TEMPLATE_IDS, $locale), [
                'username' => $username,
                'code' => $code,
                'verification_url' => $verificationUrl,
            ]);
        $this->mailer->send($email);
    }
}
