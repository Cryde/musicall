<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Service\Mail\EmailFactory;
use App\Service\User\EmailVerificationCodeGenerator;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class EmailVerificationCodeEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(string $recipientEmail, string $username, string $code, string $locale): void
    {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('verification_code.subject', ['code' => $code], 'emails'),
            template: 'email/verification_code.html.twig',
            context: [
                'username' => $username,
                'code' => $code,
                'lifetime_minutes' => EmailVerificationCodeGenerator::EXPIRY_MINUTES,
            ],
            tag: 'user-confirm-email',
        ));
    }
}
