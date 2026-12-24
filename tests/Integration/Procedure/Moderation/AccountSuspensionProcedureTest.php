<?php

declare(strict_types=1);

namespace App\Tests\Integration\Procedure\Moderation;

use App\Entity\User;
use App\Enum\Moderation\ModerationActionType;
use App\Repository\Moderation\ModerationActionRepository;
use App\Service\Procedure\Moderation\AccountSuspensionProcedure;
use App\Tests\Factory\User\DeviceTokenFactory;
use App\Tests\Factory\User\RefreshTokenFactory;
use App\Tests\Factory\User\UserFactory;
use App\Tests\OpenSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class AccountSuspensionProcedureTest extends KernelTestCase
{
    public function test_suspending_ends_sessions_and_push_and_is_recorded(): void
    {
        $moderator = UserFactory::new()->asAdminUser()->create();
        $account = UserFactory::new()->create([
            'username' => 'spammer',
            'email' => 'spammer@test.com',
            'token' => 'token-abc',
            'resetRequestDatetime' => new \DateTime('2 minutes ago'),
        ]);
        DeviceTokenFactory::createSequence([
            ['token' => 'spammer-push', 'user' => $account],
            ['token' => 'moderator-push', 'user' => $moderator],
        ]);
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'spammer-browser', 'username' => $account->username, 'family' => 'browser-family'],
            ['refreshToken' => 'spammer-old-phone', 'username' => $account->username],
            ['refreshToken' => 'moderator', 'username' => $moderator->username, 'family' => 'moderator-family'],
        ]);

        $this->procedure()->suspend($account, 'Spam répété', $moderator);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $this->assertSame(['refresh_tokens' => ['moderator'], 'push_tokens' => ['moderator-push']], OpenSessions::all());
        $suspended = $entityManager->find(User::class, $account->id);
        $this->assertSame([true, null, null], [$suspended?->isSuspended(), $suspended?->token, $suspended?->resetRequestDatetime]);
        $actions = self::getContainer()->get(ModerationActionRepository::class)->findAll();
        $this->assertCount(1, $actions);
        $this->assertSame(ModerationActionType::AccountSuspended, $actions[0]->type);
        $this->assertSame('Spam répété', $actions[0]->reason);
        $this->assertSame($moderator->id, $actions[0]->moderator->id);
    }

    public function test_lifting_restores_the_account_and_is_recorded(): void
    {
        $moderator = UserFactory::new()->asAdminUser()->create();
        $account = UserFactory::new()->create([
            'username' => 'spammer',
            'email' => 'spammer@test.com',
            'suspensionDatetime' => new \DateTimeImmutable(),
            'suspensionReason' => 'Spam répété',
        ]);

        $this->procedure()->lift($account, $moderator);

        $this->assertFalse($account->isSuspended());
        $this->assertNull($account->suspensionReason);
        $actions = self::getContainer()->get(ModerationActionRepository::class)->findAll();
        $this->assertSame(ModerationActionType::SuspensionLifted, $actions[0]->type);
    }

    private function procedure(): AccountSuspensionProcedure
    {
        return self::getContainer()->get(AccountSuspensionProcedure::class);
    }
}
