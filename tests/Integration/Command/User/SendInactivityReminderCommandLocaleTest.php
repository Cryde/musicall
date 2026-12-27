<?php

declare(strict_types=1);

namespace App\Tests\Integration\Command\User;

use App\Tests\Factory\User\UserFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/** Kept apart from SendInactivityReminderCommandTest, which stubs the email out: here it has to reach the mailer. */
#[ResetDatabase]
class SendInactivityReminderCommandLocaleTest extends KernelTestCase
{
    public function test_an_english_user_gets_the_english_email(): void
    {
        self::bootKernel();
        UserFactory::new()->create([
            'username' => 'jane',
            'email' => 'inactive@example.com',
            'locale' => 'en',
            'confirmationDatetime' => new \DateTimeImmutable('-1 year'),
            'lastLoginDatetime' => new \DateTimeImmutable('-90 days'),
        ]);

        $commandTester = new CommandTester(new Application(self::$kernel)->find('app:user:send-inactivity-reminder'));
        $commandTester->execute([]);

        $commandTester->assertCommandIsSuccessful();
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('We miss you, jane! 🎸', $email->getSubject());
        $this->assertEmailAddressContains($email, 'To', 'inactive@example.com');
    }
}
