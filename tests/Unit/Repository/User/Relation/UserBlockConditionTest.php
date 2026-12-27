<?php declare(strict_types=1);

namespace App\Tests\Unit\Repository\User\Relation;

use App\Repository\User\Relation\UserBlockCondition;
use PHPUnit\Framework\TestCase;

/** The DQL is pinned whole: losing half of a condition shows a member someone a block hides (#1117). */
class UserBlockConditionTest extends TestCase
{
    public function test_two_users_find_each_other_only_without_a_block_in_either_direction(): void
    {
        $this->assertSame(
            'NOT EXISTS (SELECT author_block.id FROM App\Entity\User\Relation\UserBlock author_block'
            . ' WHERE (author_block.blocker = :viewer AND author_block.blocked = author)'
            . ' OR (author_block.blocker = author AND author_block.blocked = :viewer))',
            new UserBlockCondition()->notBlockedEitherWay('author', 'viewer'),
        );
    }

    public function test_a_thread_is_hidden_from_the_one_who_blocked_and_never_when_it_is_a_band_channel(): void
    {
        $this->assertSame(
            '(thread.bandSpace IS NOT NULL OR NOT EXISTS (SELECT thread_block.id'
            . ' FROM App\Entity\User\Relation\UserBlock thread_block, App\Entity\Message\MessageParticipant thread_participant'
            . ' WHERE thread_participant.thread = thread AND thread_participant.participant = thread_block.blocked'
            . ' AND thread_block.blocker = :user))',
            new UserBlockCondition()->threadNotHiddenBy('thread', 'user'),
        );
    }
}
