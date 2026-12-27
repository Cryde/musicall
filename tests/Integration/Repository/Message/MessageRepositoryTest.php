<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository\Message;

use App\Repository\Message\MessageRepository;
use App\Tests\Factory\Message\MessageFactory;
use App\Tests\Factory\User\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class MessageRepositoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    #[DataProvider('timesSinceTheRegistration')]
    public function test_the_age_of_a_top_messager_counts_full_days(string $sinceTheRegistration, int $expectedDays): void
    {
        self::bootKernel();
        $author = UserFactory::new()->asBaseUser()->create();
        MessageFactory::new(['author' => $author, 'creationDatetime' => new \DateTimeImmutable('2026-06-10 10:00:00')])->create();
        $registration = \DateTimeImmutable::createFromInterface($author->creationDatetime);
        self::mockTime($registration->modify($sinceTheRegistration));

        $topMessagers = self::getContainer()->get(MessageRepository::class)
            ->findTopMessagers(new \DateTimeImmutable('2026-06-01'), new \DateTimeImmutable('2026-07-01'));

        $this->assertEquals([[
            'user_id' => $author->id,
            'username' => 'base_admin',
            'message_count' => 1,
            'account_age_days' => $expectedDays,
            'creation_datetime' => $registration,
        ]], $topMessagers);
    }

    /** @return iterable<string, array{string, int}> */
    public static function timesSinceTheRegistration(): iterable
    {
        yield 'a second before 30 days' => ['+30 days -1 second', 29];
        yield 'exactly 30 days' => ['+30 days', 30];
        yield 'a second after 30 days' => ['+30 days +1 second', 30];
    }
}
