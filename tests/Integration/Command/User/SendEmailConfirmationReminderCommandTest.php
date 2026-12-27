<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command\User;

use App\Command\User\SendEmailConfirmationReminderCommand;
use App\Entity\User;
use App\Enum\User\UserEmailType;
use App\Repository\User\UserEmailLogRepository;
use App\Service\Mail\User\EmailVerificationReminderEmail;
use App\Service\User\EmailVerificationCodeGenerator;
use App\Tests\Factory\User\UserEmailLogFactory;
use App\Tests\Factory\User\UserFactory;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;


#[ResetDatabase]
class SendEmailConfirmationReminderCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private CommandTester $commandTester;
    private EmailVerificationReminderEmail&Stub $reminderEmail;

    protected function setUp(): void
    {
        self::bootKernel();
        parent::setUp();

        $this->reminderEmail = $this->createStub(EmailVerificationReminderEmail::class);
        self::getContainer()->set(EmailVerificationReminderEmail::class, $this->reminderEmail);

        $codeGeneratorStub = $this->createStub(EmailVerificationCodeGenerator::class);
        $codeGeneratorStub->method('generate')->willReturn('123456');
        self::getContainer()->set(EmailVerificationCodeGenerator::class, $codeGeneratorStub);

        /** @var SendEmailConfirmationReminderCommand $command */
        $command = self::getContainer()->get(SendEmailConfirmationReminderCommand::class);
        $this->commandTester = new CommandTester($command);
    }

    public function test_command_with_no_unconfirmed_users(): void
    {
        $this->commandTester->execute([]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 users with unconfirmed email', $output);
        $this->assertStringContainsString('No users to notify', $output);
    }

    public function test_command_finds_unconfirmed_users(): void
    {
        $this->createUnconfirmedUser(5);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 1 users with unconfirmed email', $output);
        $this->assertStringContainsString('[DRY-RUN] Would send reminder #1 to:', $output);
    }

    /** @return iterable<string, array{string, int}> */
    public static function registrationsAroundTwoDaysAgo(): iterable
    {
        yield 'a second less than two days' => ['2026-06-13 10:00:01', 0];
        yield 'exactly two days' => ['2026-06-13 10:00:00', 0];
        yield 'a second more' => ['2026-06-13 09:59:59', 1];
    }

    #[DataProvider('registrationsAroundTwoDaysAgo')]
    public function test_a_reminder_waits_for_more_than_two_days_after_the_registration(string $registration, int $found): void
    {
        self::mockTime('2026-06-15 10:00:00');
        UserFactory::new()->create(['confirmationDatetime' => null, 'creationDatetime' => new \DateTimeImmutable($registration)]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $this->assertStringContainsString(sprintf('Found %d users with unconfirmed email', $found), $this->commandTester->getDisplay());
    }

    /** @return iterable<string, array{string, int}> */
    public static function firstRemindersAroundTwoDaysAgo(): iterable
    {
        yield 'a second less than two days' => ['2026-06-13 10:00:01', 0];
        yield 'exactly two days' => ['2026-06-13 10:00:00', 0];
        yield 'a second more' => ['2026-06-13 09:59:59', 1];
    }

    #[DataProvider('firstRemindersAroundTwoDaysAgo')]
    public function test_the_second_reminder_waits_for_more_than_two_days_after_the_first(string $firstReminder, int $sent): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $user = UserFactory::new()->create(['confirmationDatetime' => null, 'creationDatetime' => new \DateTimeImmutable('2026-06-01 10:00:00')]);
        UserEmailLogFactory::new()->emailConfirmationReminder(1)->create(['user' => $user, 'sentDatetime' => new \DateTimeImmutable($firstReminder)]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Emails to send: ' . $sent, $output);
        $this->assertStringContainsString('Skipped (reminder sent within 2 days): ' . (1 - $sent), $output);
    }

    public function test_command_respects_since_days_option(): void
    {
        // User registered 3 days ago (should not be found with default 2 days, but should be with 5 days)
        $this->createUnconfirmedUser(3);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 1 users with unconfirmed email', $output);

        // With 5 days threshold, user registered 3 days ago should NOT be found
        $this->commandTester->execute(['--dry-run' => true, '--since-days' => '5']);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 users with unconfirmed email', $output);
    }

    public function test_command_respects_limit_option(): void
    {
        $this->createUnconfirmedUser(5);
        $this->createUnconfirmedUser(6);
        $this->createUnconfirmedUser(7);

        $this->commandTester->execute(['--dry-run' => true, '--limit' => '2']);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Reached limit of 2 emails', $output);
        $this->assertStringContainsString('Emails to send: 2', $output);
    }

    public function test_command_skips_users_with_max_reminders_reached(): void
    {
        $user = $this->createUnconfirmedUser(5);

        // Simulate 2 reminders already sent
        UserEmailLogFactory::new()->emailConfirmationReminder(1)->create(['user' => $user]);
        UserEmailLogFactory::new()->emailConfirmationReminder(2)->create(['user' => $user]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Emails to send: 0', $output);
        $this->assertStringContainsString('Skipped (max 2 reminders reached): 1', $output);
    }

    public function test_command_sends_second_reminder_after_first(): void
    {
        $user = $this->createUnconfirmedUser(5);

        // Simulate 1 reminder already sent (more than 2 days ago)
        UserEmailLogFactory::new()
            ->emailConfirmationReminder(1)
            ->create([
                'user' => $user,
                'sentDatetime' => new \DateTimeImmutable('-3 days'),
            ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('[DRY-RUN] Would send reminder #2 to:', $output);
        $this->assertStringContainsString('Emails to send: 1', $output);
    }

    public function test_command_logs_sent_emails(): void
    {
        $this->createUnconfirmedUser(5);

        /** @var UserEmailLogRepository $repository */
        $repository = self::getContainer()->get(UserEmailLogRepository::class);
        $this->assertSame(0, $repository->count());

        $this->commandTester->execute([]);

        $this->assertSame(1, $repository->count());

        // Verify the log has correct email type
        $logs = $repository->findAll();
        $this->assertSame(UserEmailType::EMAIL_CONFIRMATION_REMINDER, $logs[0]->emailType);
        $this->assertSame(['reminder_number' => 1], $logs[0]->metadata);
    }

    public function test_command_logs_correct_reminder_number_for_second_reminder(): void
    {
        $user = $this->createUnconfirmedUser(5);
        UserEmailLogFactory::new()
            ->emailConfirmationReminder(1)
            ->create([
                'user' => $user,
                'sentDatetime' => new \DateTimeImmutable('-3 days'),
            ]);

        $this->commandTester->execute([]);

        /** @var UserEmailLogRepository $repository */
        $repository = self::getContainer()->get(UserEmailLogRepository::class);
        $logs = $repository->findBy(['user' => $user], ['sentDatetime' => 'DESC']);

        $this->assertCount(2, $logs);
        // The most recent log should be reminder #2
        $this->assertSame(['reminder_number' => 2], $logs[0]->metadata);
    }

    public function test_dry_run_does_not_log_emails(): void
    {
        $this->createUnconfirmedUser(5);

        /** @var UserEmailLogRepository $repository */
        $repository = self::getContainer()->get(UserEmailLogRepository::class);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->assertSame(0, $repository->count());
    }

    public function test_command_skips_deleted_users(): void
    {
        UserFactory::new()->create([
            'confirmationDatetime' => null,
            'deletionDatetime' => new \DateTimeImmutable('-1 day'),
            'creationDatetime' => new \DateTimeImmutable('-5 days'),
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 users with unconfirmed email', $output);
    }

    public function test_command_skips_already_confirmed_users(): void
    {
        // Create confirmed user
        UserFactory::new()->create([
            'confirmationDatetime' => new \DateTimeImmutable('-3 days'),
            'creationDatetime' => new \DateTimeImmutable('-5 days'),
        ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Found 0 users with unconfirmed email', $output);
    }

    public function test_command_skips_users_with_recent_reminder(): void
    {
        $user = $this->createUnconfirmedUser(5);

        // Simulate 1 reminder sent yesterday (within 2 days)
        UserEmailLogFactory::new()
            ->emailConfirmationReminder(1)
            ->create([
                'user' => $user,
                'sentDatetime' => new \DateTimeImmutable('-1 day'),
            ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Emails to send: 0', $output);
        $this->assertStringContainsString('Skipped (reminder sent within 2 days): 1', $output);
    }

    public function test_command_sends_reminder_after_minimum_days_passed(): void
    {
        $user = $this->createUnconfirmedUser(5);

        // Simulate 1 reminder sent exactly 2 days ago (should allow new reminder)
        UserEmailLogFactory::new()
            ->emailConfirmationReminder(1)
            ->create([
                'user' => $user,
                'sentDatetime' => new \DateTimeImmutable('-3 days'),
            ]);

        $this->commandTester->execute(['--dry-run' => true]);

        $this->commandTester->assertCommandIsSuccessful();
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('[DRY-RUN] Would send reminder #2 to:', $output);
        $this->assertStringContainsString('Emails to send: 1', $output);
        $this->assertStringContainsString('Skipped (reminder sent within 2 days): 0', $output);
    }

    public function test_command_fails_with_invalid_since_days(): void
    {
        $this->commandTester->execute(['--since-days' => '0']);

        $this->assertSame(1, $this->commandTester->getStatusCode());
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Option --since-days must be a positive number', $output);
    }

    public function test_command_fails_with_negative_since_days(): void
    {
        $this->commandTester->execute(['--since-days' => '-5']);

        $this->assertSame(1, $this->commandTester->getStatusCode());
        $output = $this->commandTester->getDisplay();
        $this->assertStringContainsString('Option --since-days must be a positive number', $output);
    }

    public function test_a_failed_email_is_logged_with_its_exception(): void
    {
        $user = $this->createUnconfirmedUser(5);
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
        $this->assertSame('Failed to send the email confirmation reminder email', $errors[0]->message);
        // The id and not the address: this context goes to Sentry.
        $this->assertSame(['user_id' => (string) $user->id, 'exception' => $providerDown], $errors[0]->context);
    }

    private function createUnconfirmedUser(int $daysAgo): User
    {
        /** @var User $user */
        $user = UserFactory::new()->create([
            'confirmationDatetime' => null,
            'creationDatetime' => new \DateTimeImmutable(sprintf('-%d days', $daysAgo)),
        ]);

        return $user;
    }
}
