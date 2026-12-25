<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Service\Mail\EmailFactory;
use App\Service\User\EmailVerificationCodeGenerator;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class EmailVerificationReminderEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(
        string $recipientEmail,
        string $username,
        string $code,
        string $verificationUrl,
        string $locale,
    ): void {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('verification_reminder.subject', ['username' => $username], 'emails'),
            template: 'email/verification_reminder.html.twig',
            context: [
                'username' => $username,
                'code' => $code,
                'verification_url' => $verificationUrl,
                'lifetime_minutes' => EmailVerificationCodeGenerator::EXPIRY_MINUTES,
            ],
            tag: 'user-reminder-confirm-email',
        ));
    }
}
