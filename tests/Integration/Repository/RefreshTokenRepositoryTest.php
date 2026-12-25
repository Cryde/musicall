<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Repository\RefreshTokenRepository;
use App\Tests\Factory\User\RefreshTokenFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
class RefreshTokenRepositoryTest extends KernelTestCase
{
    /** The column ignores case, so the account's own sessions already match its new name (#1578). */
    public function test_a_rename_that_only_changes_the_case_keeps_the_sessions(): void
    {
        RefreshTokenFactory::createSequence([
            ['refreshToken' => 'laptop', 'username' => 'bob', 'family' => 'laptop-family'],
            ['refreshToken' => 'old-phone', 'username' => 'bob'],
        ]);

        $repository = self::getContainer()->get(RefreshTokenRepository::class);
        $repository->renameUsername('bob', 'Bob');

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->assertSame(
            ['Bob', 'Bob'],
            [$repository->findOneBy(['refreshToken' => 'laptop'])?->getUsername(), $repository->findOneBy(['refreshToken' => 'old-phone'])?->getUsername()],
        );
    }
}
