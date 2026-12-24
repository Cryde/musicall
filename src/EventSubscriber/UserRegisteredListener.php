<?php declare(strict_types=1);

namespace App\EventSubscriber;

use App\Event\UserRegisteredEvent;
use App\Service\User\EmailVerificationService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
readonly class UserRegisteredListener
{
    public function __construct(
        private EmailVerificationService $emailVerificationService,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(UserRegisteredEvent $event): void
    {
        // The account is already saved: an email that fails to leave never turns its sign-up into a 500
        try {
            $this->emailVerificationService->generateAndSend($event->user);
        } catch (\Throwable $e) {
            $this->logger->error('Failed to send the verification code email', [
                'user_id' => (string) $event->user->id,
                'exception' => $e,
            ]);
        }
    }
}
