<?php declare(strict_types=1);

namespace App\Repository\Message;

use Doctrine\ORM\QueryBuilder;

/**
 * What a bubble of a conversation shows besides the message, joined rather than left lazy, which
 * would be queries per row: its author and their profile (#1118), and the message it answers with
 * that one's author (#1380). Shared by MessageRepository and MessageAuthorExtension, which builds the
 * paginated list.
 */
readonly class ConversationPageJoin
{
    /** The `conversation_*` aliases are fixed, so it is applied once per query. */
    public function join(QueryBuilder $queryBuilder, string $messageAlias): QueryBuilder
    {
        return $queryBuilder
            ->innerJoin($messageAlias . '.author', 'conversation_author')
            ->innerJoin('conversation_author.profile', 'conversation_author_profile')
            ->leftJoin($messageAlias . '.replyTo', 'conversation_answered')
            ->leftJoin('conversation_answered.author', 'conversation_answered_author')
            ->leftJoin('conversation_answered_author.profile', 'conversation_answered_author_profile')
            ->addSelect(
                'conversation_author',
                'conversation_author_profile',
                'conversation_answered',
                'conversation_answered_author',
                'conversation_answered_author_profile',
            );
    }
}
