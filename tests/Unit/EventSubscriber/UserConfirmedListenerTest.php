<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\User;
use App\Event\UserConfirmedEvent;
use App\EventSubscriber\UserConfirmedListener;
use App\Service\Mail\Brevo\User\WelcomeEmail;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;

class UserConfirmedListenerTest extends TestCase
{
    public function test_an_email_that_fails_to_leave_is_logged(): void
    {
        $user = new User();
        $user->id = 'user-id';
        $user->email = 'test@example.com';
        $user->username = 'username';
        $failure = new TransportException('The mailer refused the call');
        $welcomeEmail = $this->createMock(WelcomeEmail::class);
        $welcomeEmail->expects($this->once())->method('send')->with('test@example.com', 'username', 'fr')->willThrowException($failure);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')
            ->with('Failed to send the welcome email', ['user_id' => 'user-id', 'exception' => $failure]);

        (new UserConfirmedListener($welcomeEmail, $logger))(new UserConfirmedEvent($user));
    }
}
