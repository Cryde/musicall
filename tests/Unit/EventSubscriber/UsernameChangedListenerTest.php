<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\Entity\User;
use App\Event\UsernameChangedEvent;
use App\EventSubscriber\UsernameChangedListener;
use App\Service\Mail\Brevo\User\UsernameChangedEmail;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;

class UsernameChangedListenerTest extends TestCase
{
    private UsernameChangedEmail&MockObject $usernameChangedEmail;
    private LoggerInterface&MockObject $logger;
    private UsernameChangedListener $listener;

    protected function setUp(): void
    {
        $this->usernameChangedEmail = $this->createMock(UsernameChangedEmail::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->listener = new UsernameChangedListener($this->usernameChangedEmail, $this->logger);
    }

    public function test_it_sends_email_when_username_changes(): void
    {
        $user = new User();
        $user->email = 'test@example.com';

        $oldUsername = 'old_username';
        $newUsername = 'new_username';
        $changedAt = new \DateTimeImmutable('2024-01-15 10:30:00');

        $event = new UsernameChangedEvent($user, $oldUsername, $newUsername, $changedAt);

        $this->usernameChangedEmail
            ->expects($this->once())
            ->method('send')
            ->with(
                'test@example.com',
                'old_username',
                'new_username',
                $changedAt
            );
        // The listener logs and swallows any failure, a mismatched argument included: this makes it loud.
        $this->logger->expects($this->never())->method('error');

        ($this->listener)($event);
    }

    public function test_it_sends_the_email_in_the_user_locale(): void
    {
        $user = new User();
        $user->email = 'test@example.com';
        $user->locale = 'en';
        $changedAt = new \DateTimeImmutable('2024-01-15 10:30:00');

        $this->usernameChangedEmail
            ->expects($this->once())
            ->method('send')
            ->with('test@example.com', 'old_username', 'new_username', $changedAt, 'en');
        $this->logger->expects($this->never())->method('error');

        ($this->listener)(new UsernameChangedEvent($user, 'old_username', 'new_username', $changedAt));
    }

    public function test_an_email_that_fails_to_leave_is_logged(): void
    {
        $user = new User();
        $user->id = 'user-id';
        $user->email = 'test@example.com';
        $failure = new TransportException('The mailer refused the call');
        $this->usernameChangedEmail->expects($this->once())->method('send')->willThrowException($failure);
        $this->logger->expects($this->once())->method('error')
            ->with('Failed to send the username changed email', ['user_id' => 'user-id', 'exception' => $failure]);

        ($this->listener)(new UsernameChangedEvent($user, 'old_username', 'new_username', new \DateTimeImmutable()));
    }
}
