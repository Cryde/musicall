<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Entity\User;
use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class ResetPasswordEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(string $recipientEmail, string $username, string $changePasswordLink, string $locale): void
    {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('reset_password.subject', [], 'emails'),
            template: 'email/reset_password.html.twig',
            context: [
                'username' => $username,
                'change_password_link' => $changePasswordLink,
                'lifetime_minutes' => User::PASSWORD_RESET_LIFETIME_MINUTES,
            ],
            tag: 'user-reset-password',
        ));
    }
}
