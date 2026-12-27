<?php

declare(strict_types=1);

namespace App\Tests\Integration\Procedure\Moderation;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Enum\Moderation\ModerationActionType;
use App\Repository\Moderation\ModerationActionRepository;
use App\Repository\RefreshTokenRepository;
use App\Repository\User\DeviceTokenRepository;
use App\Service\Procedure\Moderation\AccountSuspensionProcedure;
use App\Tests\Factory\User\DeviceTokenFactory;
use App\Tests\Factory\User\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class AccountSuspensionProcedureTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    public function test_suspending_ends_sessions_and_push_and_is_recorded(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $moderator = UserFactory::new()->asAdminUser()->create();
        $account = UserFactory::new()->create(['username' => 'spammer', 'email' => 'spammer@test.com']);
        DeviceTokenFactory::new(['user' => $account])->create();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $refreshToken = RefreshToken::createForUserWithTtl('a-refresh-token', $account, 3600);
        $entityManager->persist($refreshToken);
        $entityManager->flush();

        $this->procedure()->suspend($account, 'Spam répété', $moderator);

        $entityManager->clear();
        $this->assertSame(0, $entityManager->getRepository(RefreshToken::class)->count(['username' => 'spammer']));
        $this->assertSame(0, self::getContainer()->get(DeviceTokenRepository::class)->count());
        $actions = self::getContainer()->get(ModerationActionRepository::class)->findAll();
        $this->assertCount(1, $actions);
        $this->assertSame(ModerationActionType::AccountSuspended, $actions[0]->type);
        $this->assertSame('Spam répété', $actions[0]->reason);
        $this->assertSame($moderator->id, $actions[0]->moderator->id);
        $this->assertEquals(new \DateTimeImmutable('2026-06-15 10:00:00'), $actions[0]->creationDatetime);
        $this->assertEquals(new \DateTimeImmutable('2026-06-15 10:00:00'), $entityManager->find(User::class, $account->id)?->suspensionDatetime);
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

    public function test_a_member_may_be_suspended_by_a_moderator(): void
    {
        $this->expectNotToPerformAssertions();

        $this->procedure()->assertSuspendable(UserFactory::new()->create(), UserFactory::new()->asAdminUser()->create());
    }

    public function test_an_administrator_may_not_be_suspended(): void
    {
        $administrator = UserFactory::new()->create(['roles' => ['ROLE_ADMIN']]);

        $this->expectExceptionObject(new AccessDeniedHttpException('Un administrateur ne peut pas être suspendu'));

        $this->procedure()->assertSuspendable($administrator, UserFactory::new()->asAdminUser()->create());
    }

    public function test_nobody_suspends_themselves(): void
    {
        $member = UserFactory::new()->create();

        $this->expectExceptionObject(new AccessDeniedHttpException('Un administrateur ne peut pas être suspendu'));

        $this->procedure()->assertSuspendable($member, $member);
    }

    private function procedure(): AccountSuspensionProcedure
    {
        return new AccountSuspensionProcedure(
            self::getContainer()->get(EntityManagerInterface::class),
            new RefreshTokenRepository(self::getContainer()->get(ManagerRegistry::class)),
            self::getContainer()->get(DeviceTokenRepository::class),
            self::getContainer()->get(ClockInterface::class),
        );
    }
}
