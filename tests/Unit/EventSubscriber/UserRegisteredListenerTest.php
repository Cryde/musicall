<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\User;
use App\Event\UserRegisteredEvent;
use App\EventSubscriber\UserRegisteredListener;
use App\Service\User\EmailVerificationService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;

class UserRegisteredListenerTest extends TestCase
{
    public function test_an_email_that_fails_to_leave_is_logged(): void
    {
        $user = new User();
        $user->id = 'user-id';
        $failure = new TransportException('The mailer refused the call');
        $emailVerificationService = $this->createMock(EmailVerificationService::class);
        $emailVerificationService->expects($this->once())->method('generateAndSend')->with($user)->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with('Failed to send the verification code email', ['user_id' => 'user-id', 'exception' => $failure]);

        (new UserRegisteredListener($emailVerificationService, $logger))(new UserRegisteredEvent($user));
    }
}
