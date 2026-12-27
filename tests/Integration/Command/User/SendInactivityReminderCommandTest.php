<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command\User;

use App\Command\User\SendInactivityReminderCommand;
use App\Entity\User\UserNotificationPreference;
use App\Enum\User\UserEmailType;
use App\Repository\User\UserEmailLogRepository;
use App\Service\Mail\User\InactivityReminderEmail;
use App\Tests\Factory\User\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class SendInactivityReminderCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private CommandTester $commandTester;
    private InactivityReminderEmail&Stub $reminderEmail;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();

        // Stub the email service to avoid actually sending emails
        $this->reminderEmail = $this->createStub(InactivityReminderEmail::class);
        self::getContainer()->set(InactivityReminderEmail::class, $this->reminderEmail);

        $application = new Application(self::$kernel);
        $command = $application->find('app:user:send-inactivity-reminder');
        $this->commandTester = new CommandTester($command);
    }

    public function test_command_with_no_inactive_users(): void
    {
        $this->commandTester->execute([]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 inactive users', $output);
        $this->assertStringContainsString('No inactive users to notify', $output);
    }

    public function test_command_finds_inactive_users(): void
    {
        $this->createInactiveUser(90);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 1 inactive users', $output);
        $this->assertStringContainsString('[DRY-RUN] Would send to:', $output);
    }

    /** @return iterable<string, array{string, int}> */
    public static function lastVisitsAround60DaysAgo(): iterable
    {
        yield 'a second less than 60 days' => ['2026-04-16 10:00:01', 0];
        yield 'exactly 60 days' => ['2026-04-16 10:00:00', 0];
        yield 'a second more' => ['2026-04-16 09:59:59', 1];
    }

    #[DataProvider('lastVisitsAround60DaysAgo')]
    public function test_a_member_is_inactive_after_more_than_60_days(string $lastSeen, int $found): void
    {
        self::mockTime('2026-06-15 10:00:00');
        UserFactory::new()->create([
            'confirmationDatetime' => new DateTimeImmutable('2026-01-01 10:00:00'),
            'lastActivityDatetime' => new DateTimeImmutable($lastSeen),
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $this->assertStringContainsString(sprintf('Found %d inactive users', $found), $this->commandTester->getDisplay());
    }

    public function test_command_respects_since_days_option(): void
    {
        // User inactive for 30 days (should not be found with default 60 days)
        $this->createInactiveUser(30);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 inactive users', $output);

        // Now with 20 days threshold, should find the user
        $this->commandTester->execute(['--dry-run' => true, '--since-days' => '20']);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 1 inactive users', $output);
    }

    public function test_command_respects_limit_option(): void
    {
        $this->createInactiveUser(90);
        $this->createInactiveUser(100);
        $this->createInactiveUser(110);

        $this->commandTester->execute(['--dry-run' => true, '--limit' => '2']);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Reached limit of 2 emails', $output);
        $this->assertStringContainsString('Emails to send: 2', $output);
    }

    public function test_command_skips_already_notified_users(): void
    {
        $this->createInactiveUser(90);

        // First run - should send
        $this->commandTester->execute([]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Emails sent: 1', $output);
        $this->assertStringContainsString('Skipped (already sent): 0', $output);

        // Second run - should skip
        $this->commandTester->execute([]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Emails sent: 0', $output);
        $this->assertStringContainsString('Skipped (already sent): 1', $output);
    }

    public function test_command_logs_sent_emails(): void
    {
        $this->createInactiveUser(90);

        $repository = self::getContainer()->get(UserEmailLogRepository::class);
        $this->assertSame(0, $repository->count());

        $this->commandTester->execute([]);

        $this->assertSame(1, $repository->count());
    }

    public function test_dry_run_does_not_log_emails(): void
    {
        $this->createInactiveUser(90);

        $repository = self::getContainer()->get(UserEmailLogRepository::class);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->assertSame(0, $repository->count());
    }

    public function test_command_only_finds_confirmed_users(): void
    {
        // Create unconfirmed user (inactive)
        UserFactory::new()->create([
            'confirmationDatetime' => null,
            'lastLoginDatetime' => new \DateTimeImmutable('-90 days'),
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 inactive users', $output);
    }

    public function test_command_only_finds_users_who_have_logged_in(): void
    {
        // Create user who never logged in
        UserFactory::new()->create([
            'confirmationDatetime' => new \DateTimeImmutable('-90 days'),
            'lastLoginDatetime' => null,
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 inactive users', $output);
    }

    /** A refresh token renews itself for months without a login: activity is what says a member is gone (#1024). */
    public function test_command_skips_a_member_active_long_after_their_last_login(): void
    {
        UserFactory::new()->create([
            'confirmationDatetime' => new \DateTimeImmutable('-1 year'),
            'lastLoginDatetime' => new \DateTimeImmutable('-200 days'),
            'lastActivityDatetime' => new DateTimeImmutable('-2 days'),
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 inactive users', $output);
    }

    public function test_command_tells_an_inactive_member_when_they_were_last_seen(): void
    {
        $lastSeen = new DateTimeImmutable('-90 days');
        $user = UserFactory::new()->create([
            'confirmationDatetime' => new \DateTimeImmutable('-1 year'),
            'lastLoginDatetime' => new \DateTimeImmutable('-200 days'),
            'lastActivityDatetime' => $lastSeen,
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 1 inactive users', $output);
        $this->assertStringContainsString(sprintf('[DRY-RUN] Would send to: %s (%s) - last seen: %s', $user->username, $user->email, $lastSeen->format('d/m/Y')), $output);
    }

    public function test_command_skips_users_who_disabled_activity_reminder(): void
    {
        $user = $this->createInactiveUser(90);

        // Create notification preference with activity reminder disabled
        $preference = new UserNotificationPreference();
        $preference->user = $user;
        $preference->activityReminder = false;
        $user->notificationPreference = $preference;

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($preference);
        $em->flush();

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 1 inactive users', $output);
        $this->assertStringContainsString('Emails to send: 0', $output);
        $this->assertStringContainsString('Skipped (user preferences): 1', $output);
    }

    public function test_command_fails_with_invalid_since_days(): void
    {
        $this->commandTester->execute(['--since-days' => '0']);

        $this->assertSame(1, $this->commandTester->getStatusCode());
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Option --since-days must be a positive number', $output);
    }

    public function test_a_failed_email_is_logged_with_its_exception(): void
    {
        $user = $this->createInactiveUser(90);
        $providerDown = new \RuntimeException('the email provider is down');
        $this->reminderEmail->method('send')->willThrowException($providerDown);
        $records = new TestHandler(Level::Error);
        $logger = self::getContainer()->get('monolog.logger');
        $this->assertInstanceOf(Logger::class, $logger);
        $logger->pushHandler($records);

        $this->commandTester->execute([]);

        $this->assertStringContainsString('Errors: 1', $this->commandTester->getDisplay());
        $errors = $records->getRecords();
        $this->assertCount(1, $errors);
        $this->assertSame('Failed to send the inactivity reminder email', $errors[0]->message);
        // The id and not the address: this context goes to Sentry.
        $this->assertSame(['user_id' => (string) $user->id, 'exception' => $providerDown], $errors[0]->context);
    }

    private function createInactiveUser(int $daysAgo): \App\Entity\User
    {
        return UserFactory::new()->create([
            'confirmationDatetime' => new \DateTimeImmutable('-1 year'),
            'lastLoginDatetime' => new \DateTimeImmutable(sprintf('-%d days', $daysAgo)),
        ]);
    }
}
