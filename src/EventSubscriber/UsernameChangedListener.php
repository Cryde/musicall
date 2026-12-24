<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Event\UsernameChangedEvent;
use App\Service\Mail\Brevo\User\UsernameChangedEmail;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
readonly class UsernameChangedListener
{
    public function __construct(
        private UsernameChangedEmail $usernameChangedEmail,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(UsernameChangedEvent $event): void
    {
        // The username is already changed: an email that fails to leave never turns that into a 500
        try {
            $this->usernameChangedEmail->send(
                $event->user->email,
                $event->oldUsername,
                $event->newUsername,
                $event->changedAt,
                $event->user->locale,
            );
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send the username changed email', [
                'user_id' => (string) $event->user->id,
                'exception' => $e,
            ]);
        }
    }
}
