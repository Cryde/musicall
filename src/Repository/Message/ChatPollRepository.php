<?php declare(strict_types=1);

namespace App\Repository\Message;

use App\Entity\BandSpace\BandSpace;
use App\Entity\Message\ChatPoll;
use App\Entity\Message\ChatPollOption;
use App\Entity\Message\Message;
use App\Enum\Message\ChatPollKind;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ChatPoll>
 *
 * @phpstan-type OpenPollRow array{messageId: string, content: string, authorId: string, authorUsername: string, authorIsDeleted: bool}
 */
class ChatPollRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ChatPoll::class);
    }

    public function existsForMessage(Message $message): bool
    {
        return $this->count(['message' => $message]) > 0;
    }

    /** Through the ORM, whose cascade takes the answers and the votes along. */
    public function deleteByMessage(Message $message): void
    {
        $this->getEntityManager()->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($message): void {
            $poll = $this->findOneByMessageForUpdate($message);
            if ($poll instanceof ChatPoll) {
                $entityManager->remove($poll);
            }
        });
    }

    /**
     * The polls of a page of messages, answers and votes included, in one query.
     *
     * @param list<string> $messageIds
     *
     * @return array<string, ChatPoll> message id => its poll
     */
    public function findByMessageIds(array $messageIds): array
    {
        if ($messageIds === []) {
            return [];
        }

        $polls = [];
        foreach ($this->withAnswers($messageIds)->getQuery()->getResult() as $poll) {
            $polls[(string) $poll->message->id] = $poll;
        }

        return $polls;
    }

    /**
     * The messages of the space's polls that still take votes. Not locked: a locking read of this query would
     * hold every row it scans, other bands' polls and the thread included.
     *
     * @return list<string>
     */
    public function findOpenMessageIdsByBandSpace(BandSpace $bandSpace): array
    {
        $messageIds = $this->openInBandSpace($bandSpace)
            ->select('IDENTITY(poll.message)')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(strval(...), $messageIds));
    }

    /**
     * What the open polls bar says of the space's polls that still take votes (#1647), newest first. Scalars
     * only: a User hydrated brings three profile tables along (#730).
     *
     * @param DateTimeImmutable $slotsFrom leaves out the date polls with no slot since: nobody closes those, so
     *                                     they pile up (#1646)
     *
     * @return list<OpenPollRow>
     */
    public function findOpenByBandSpace(BandSpace $bandSpace, DateTimeImmutable $slotsFrom): array
    {
        $rows = $this->openInBandSpace($bandSpace)
            ->select('message.id AS messageId', 'message.content', 'author.id AS authorId', 'author.username', 'author.deletionDatetime')
            ->join('message.author', 'author')
            ->andWhere('poll.kind != :dates OR EXISTS (SELECT slot.id FROM ' . ChatPollOption::class . ' slot WHERE slot.poll = poll AND slot.startDatetime >= :slots_from)')
            ->setParameter('dates', ChatPollKind::Dates)
            ->setParameter('slots_from', $slotsFrom)
            ->orderBy('message.creationDatetime', 'DESC')
            ->addOrderBy('message.id', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): array => [
            'messageId' => (string) $row['messageId'],
            'content' => $row['content'],
            'authorId' => (string) $row['authorId'],
            'authorUsername' => $row['username'],
            'authorIsDeleted' => $row['deletionDatetime'] !== null,
        ], $rows));
    }

    /** The message's poll, under the same rules as findByMessageIdsForUpdate(). */
    public function findOneByMessageForUpdate(Message $message): ?ChatPoll
    {
        return $this->findByMessageIdsForUpdate([(string) $message->id])[0] ?? null;
    }

    /**
     * These messages' polls, locked until the transaction ends. Only other locks may come before it there: a
     * plain read fixes the snapshot, and a vote committed while the lock was awaited is then missed, or
     * fails the transaction (error 1020).
     *
     * The poll rows alone are locked: every write to a poll takes its row first, so that is enough to run
     * them one after the other, and locking the votes too would block other polls through their index gaps.
     *
     * @param list<string> $messageIds
     *
     * @return list<ChatPoll>
     */
    public function findByMessageIdsForUpdate(array $messageIds): array
    {
        $lockedIds = $this->createQueryBuilder('poll')
            ->select('poll.id')
            ->where('poll.message IN (:message_ids)')
            ->setParameter('message_ids', $messageIds)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getSingleColumnResult();
        if ($lockedIds === []) {
            return [];
        }

        // Refreshed, because a copy already in memory may predate the lock.
        return $this->withAnswers($messageIds)
            ->addSelect('message')
            ->join('poll.message', 'message')
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    private function openInBandSpace(BandSpace $bandSpace): QueryBuilder
    {
        return $this->createQueryBuilder('poll')
            ->join('poll.message', 'message')
            ->join('message.thread', 'thread')
            ->where('thread.bandSpace = :band_space')
            ->andWhere('poll.closedDatetime IS NULL')
            ->setParameter('band_space', $bandSpace);
    }

    /** @param list<string> $messageIds */
    private function withAnswers(array $messageIds): QueryBuilder
    {
        return $this->createQueryBuilder('poll')
            ->addSelect('answer', 'vote')
            ->join('poll.options', 'answer')
            ->leftJoin('answer.votes', 'vote')
            ->where('poll.message IN (:message_ids)')
            ->orderBy('poll.id', 'ASC')
            ->addOrderBy('answer.position', 'ASC')
            ->setParameter('message_ids', $messageIds);
    }
}
