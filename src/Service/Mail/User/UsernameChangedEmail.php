<?php declare(strict_types=1);

namespace App\Service\Mail\User;

use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

readonly class UsernameChangedEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(
        string $recipientEmail,
        string $oldUsername,
        string $newUsername,
        \DateTimeImmutable $changedAt,
        string $locale,
    ): void {
        $this->mailer->send($this->emailFactory->create(
            recipient: new Address($recipientEmail, $newUsername),
            locale: $locale,
            subject: new TranslatableMessage('username_changed.subject', [
                'old_username' => $oldUsername,
                'new_username' => $newUsername,
            ], 'emails'),
            template: 'email/username_changed.html.twig',
            context: [
                'old_username' => $oldUsername,
                'new_username' => $newUsername,
                'changed_at' => $changedAt->getTimestamp(),
            ],
            tag: 'user-username-changed',
        ));
    }
}
