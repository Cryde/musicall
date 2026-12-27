<?php declare(strict_types=1);

namespace App\Tests\Unit\Repository\User;

use App\Repository\User\UserVisibilityCondition;
use PHPUnit\Framework\TestCase;

class UserVisibilityConditionTest extends TestCase
{
    public function test_closed_and_suspended_accounts_are_both_left_out(): void
    {
        $this->assertSame(
            'author.deletionDatetime IS NULL AND author.suspensionDatetime IS NULL',
            new UserVisibilityCondition()->publiclyVisible('author'),
        );
    }
}
