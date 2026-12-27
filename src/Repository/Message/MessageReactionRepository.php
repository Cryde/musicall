<?php declare(strict_types=1);

namespace App\Repository\Message;

use App\Entity\Message\Message;
use App\Entity\Message\MessageReaction;
use App\Entity\User;
use App\Service\Message\ReactionEmoji;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/**
 * @phpstan-type Reactor array{userId: string, username: string, isDeleted: bool, profileName: ?string, profileIsPublic: bool, reactedAt: \DateTimeImmutable}
 *
 * @extends ServiceEntityRepository<MessageReaction>
 */
class MessageReactionRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($registry, MessageReaction::class);
    }

    /**
     * Who left each reaction on a page of messages, in one scalar query (#1476).
     *
     * One query for the whole page and never one per message: a fifty message page asking for its own
     * reactions is the same N+1 the projection in MessageRepository::findForThread() exists to avoid.
     * Nothing is hydrated either: reading the reacting user as an entity would drag the three profile
     * tables of #730 along with it. The profile row is an owning one-to-one, so its name rides the same
     * join, for a conversation, which names people by their public name.
     *
     * A message with no reactions is absent from the result, not present with an empty list, so
     * callers read it with `?? []`. Within an emoji the reactors come in no particular order.
     *
     * An all digit key such as ☔'s `2614` comes back as an int array key: PHP casts it.
     *
     * @param string[] $messageIds
     *
     * @return array<string, array<array-key, non-empty-list<Reactor>>> message id => (emoji key => who left it)
     */
    public function findReactorsByMessageIds(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('reaction')
            ->select(
                'IDENTITY(reaction.message) AS messageId',
                'reaction.emoji AS emoji',
                'reactor.id AS userId',
                'reactor.username AS username',
                'reactor.deletionDatetime AS deletionDatetime',
                'profile.displayName AS profileName',
                'profile.isPublic AS profileIsPublic',
                'reaction.creationDatetime AS reactedAt',
            )
            ->join('reaction.user', 'reactor')
            ->join('reactor.profile', 'profile')
            ->where('reaction.message IN (:messageIds)')
            ->setParameter('messageIds', $messageIds)
            ->getQuery()
            ->getArrayResult();

        $byMessage = [];
        foreach ($rows as $row) {
            $byMessage[(string) $row['messageId']][(string) $row['emoji']][] = [
                'userId' => (string) $row['userId'],
                'username' => (string) $row['username'],
                'isDeleted' => $row['deletionDatetime'] !== null,
                'profileName' => $row['profileName'],
                'profileIsPublic' => (bool) $row['profileIsPublic'],
                'reactedAt' => $row['reactedAt'],
            ];
        }

        return $byMessage;
    }

    /**
     * The emojis already on a message, each once, for the cap on distinct emojis (#1477).
     *
     * @return list<string>
     */
    public function findEmojiKeysOn(Message $message): array
    {
        return array_values(array_map(
            strval(...),
            $this->createQueryBuilder('reaction')
                ->select('DISTINCT reaction.emoji')
                ->where('reaction.message = :message')
                ->setParameter('message', $message)
                ->getQuery()
                ->getSingleColumnResult(),
        ));
    }

    /**
     * Leaves this member's reaction on a message, or does nothing if they already left that one.
     *
     * Raw SQL for the reason MessageThreadMetaRepository::markChannelsReadForUser() gives: DQL has no
     * INSERT. Reading first and persisting second would be correct for two taps in sequence and wrong
     * for two at once, since both would find no row, both would insert, and the loser would get a 500
     * off the unique index instead of the no-op this endpoint promises. `ON DUPLICATE KEY UPDATE`
     * against `UNIQUE (message_id, user_id, emoji)` lets the database settle it in one statement.
     *
     * Nothing is lost by going round the ORM here: a reaction has no lifecycle listener, and the row
     * is read back through findReactorsByMessageIds() rather than from the identity map.
     *
     * UUID() is MariaDB's version 1 where the ORM mints version 7. Nothing reads the version, and the
     * same trade was already made for the channel backfill in #959.
     *
     * Answers whether a row was written: the duplicate path changes nothing and reports no affected
     * row, which is how a repeated tap stays silent on the live channel (#1056).
     */
    public function add(Message $message, User $user, ReactionEmoji $emoji): bool
    {
        return $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                INSERT INTO message_reaction (id, message_id, user_id, emoji, creation_datetime)
                VALUES (UUID(), :message, :user, :emoji, :now)
                ON DUPLICATE KEY UPDATE emoji = emoji
                SQL,
            [
                'message' => (string) $message->id,
                'user' => (string) $user->id,
                'emoji' => $emoji->key,
                'now' => $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        ) > 0;
    }
}
