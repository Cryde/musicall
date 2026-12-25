<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class WelcomeEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(string $recipientEmail, string $username, string $locale): void
    {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('welcome.subject', ['username' => $username], 'emails'),
            template: 'email/welcome.html.twig',
            context: ['username' => $username],
            tag: 'user-welcome-email',
        ));
    }
}
