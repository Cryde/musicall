<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Event\UserConfirmedEvent;
use App\Service\Mail\Brevo\User\WelcomeEmail;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
readonly class UserConfirmedListener
{
    public function __construct(
        private WelcomeEmail $welcomeEmail,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(UserConfirmedEvent $event): void
    {
        $user = $event->user;
        // The address is already confirmed: an email that fails to leave never turns that into a 500
        try {
            $this->welcomeEmail->send($user->email, $user->username, $user->locale);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send the welcome email', [
                'user_id' => (string) $user->id,
                'exception' => $e,
            ]);
        }
    }
}
