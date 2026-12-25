<?php declare(strict_types=1);

namespace App\Service\Mail\Message;

use App\Messenger\MessageReceivedEmailStamp;
use App\Service\Mail\EmailFactory;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Dispatched on the bus rather than through the mailer, which has no way to add a stamp, so the email
 * carries its thread and recipient to the worker without telling Brevo.
 */
readonly class MessageReceivedEmail
{
    public function __construct(
        private MessageBusInterface $bus,
        private EmailFactory $emailFactory,
    ) {
    }

    public function send(
        string $recipientEmail,
        string $username,
        string $senderUsername,
        string $messageUrl,
        string $locale,
        string $threadId,
        string $recipientId,
    ): void {
        $email = $this->emailFactory->create(
            recipient: new Address($recipientEmail, $username),
            locale: $locale,
            subject: new TranslatableMessage('message_received.subject', ['sender_username' => $senderUsername], 'emails'),
            template: 'email/message_received.html.twig',
            context: [
                'username' => $username,
                'sender_username' => $senderUsername,
                'message_url' => $messageUrl,
            ],
            tag: 'message',
        );
        $this->bus->dispatch(new SendEmailMessage($email), [new MessageReceivedEmailStamp($threadId, $recipientId)]);
    }
}
