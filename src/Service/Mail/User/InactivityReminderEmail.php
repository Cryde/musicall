<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class InactivityReminderEmail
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
            subject: new TranslatableMessage('inactivity_reminder.subject', ['username' => $username], 'emails'),
            template: 'email/inactivity_reminder.html.twig',
            context: ['username' => $username],
            tag: 'user-reminder-inactivity',
        ));
    }
}
