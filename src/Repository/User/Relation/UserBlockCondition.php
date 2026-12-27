<?php declare(strict_types=1);

namespace App\Repository\User\Relation;

use App\Entity\Message\MessageParticipant;
use App\Entity\User\Relation\UserBlock;

/** What a block hides, as conditions for the queries that list other users' content (#1117). */
readonly class UserBlockCondition
{
    /**
     * DQL condition: the user behind `$userAlias` and the one bound to `:$viewerParameter` have no
     * block between them, whichever of the two placed it. The caller binds the parameter.
     */
    public function notBlockedEitherWay(string $userAlias, string $viewerParameter): string
    {
        return sprintf(
            'NOT EXISTS (SELECT %2$s_block.id FROM %1$s %2$s_block WHERE (%2$s_block.blocker = :%3$s AND %2$s_block.blocked = %2$s)'
            . ' OR (%2$s_block.blocker = %2$s AND %2$s_block.blocked = :%3$s))',
            UserBlock::class,
            $userAlias,
            $viewerParameter,
        );
    }

    /**
     * DQL condition: the thread behind `$threadAlias` is a band channel, or a direct conversation
     * with nobody the user bound to `:$userParameter` has blocked. The caller binds the parameter.
     */
    public function threadNotHiddenBy(string $threadAlias, string $userParameter): string
    {
        return sprintf(
            '(%1$s.bandSpace IS NOT NULL OR NOT EXISTS (SELECT %1$s_block.id FROM %2$s %1$s_block, %3$s %1$s_participant'
            . ' WHERE %1$s_participant.thread = %1$s AND %1$s_participant.participant = %1$s_block.blocked'
            . ' AND %1$s_block.blocker = :%4$s))',
            $threadAlias,
            UserBlock::class,
            MessageParticipant::class,
            $userParameter,
        );
    }
}
