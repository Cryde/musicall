<?php declare(strict_types=1);

namespace App\Service\Mail\Brevo\User;

use App\Service\Mail\Brevo\BrevoTemplateId;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mailer\RemoteTemplateEmail;
use Symfony\Component\Mime\Address;

class ResetPasswordEmail
{
    private const array TEMPLATE_IDS = ['fr' => '2', 'en' => '17'];

    public function __construct(private readonly MailerInterface $mailer)
    {
    }

    public function send(string $recipientEmail, string $username, string $changePasswordLink, string $locale): void
    {
        $email = new RemoteTemplateEmail()
            ->from(new Address('no-reply@musicall.com', 'MusicAll'))
            ->to(new Address($recipientEmail, $username))
            ->template(BrevoTemplateId::forLocale(self::TEMPLATE_IDS, $locale), [
                'change_password_link' => $changePasswordLink,
                'username'          => $username,
            ]);
        $this->mailer->send($email);
    }
}
