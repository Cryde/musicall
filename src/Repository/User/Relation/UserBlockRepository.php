<?php declare(strict_types=1);

namespace App\Repository\User\Relation;

use App\Entity\User;
use App\Entity\User\Relation\UserBlock;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<UserBlock>
 */
class UserBlockRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($registry, UserBlock::class);
    }

    /**
     * Raw SQL so a repeat block is a no-op rather than a duplicate key 500 when two requests race
     * (same reasoning as DeviceTokenRepository::register()); DQL has no INSERT.
     */
    public function block(User $blocker, User $blocked): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            <<<'SQL'
                INSERT INTO user_block (id, blocker_id, blocked_id, creation_datetime)
                VALUES (UUID(), :blocker, :blocked, :now)
                ON DUPLICATE KEY UPDATE id = id
                SQL,
            [
                'blocker' => (string) $blocker->id,
                'blocked' => (string) $blocked->id,
                'now' => $this->clock->now()->format('Y-m-d H:i:s'),
            ],
        );
    }

    /** @return int the number of rows removed, 0 when there was no such block */
    public function unblock(User $blocker, string $blockedId): int
    {
        return (int) $this->getEntityManager()
            ->createQuery('DELETE FROM App\Entity\User\Relation\UserBlock b WHERE b.blocker = :blocker AND b.blocked = :blocked')
            ->setParameter('blocker', $blocker)
            ->setParameter('blocked', $blockedId)
            ->execute();
    }

    public function isBlockedEitherWay(User $first, User $second): bool
    {
        return (bool) $this->createQueryBuilder('b')
            ->select('b.id')
            ->where('(b.blocker = :first AND b.blocked = :second) OR (b.blocker = :second AND b.blocked = :first)')
            ->setParameter('first', $first)
            ->setParameter('second', $second)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The ids of everybody this user blocked or was blocked by.
     *
     * @return array<string, true> keyed by user id
     */
    public function findIdsBlockedEitherWay(User $user): array
    {
        /** @var list<array{blocker_id: string, blocked_id: string}> $rows */
        $rows = $this->createQueryBuilder('b')
            ->select('IDENTITY(b.blocker) AS blocker_id, IDENTITY(b.blocked) AS blocked_id')
            ->where('b.blocker = :user OR b.blocked = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getArrayResult();

        $ids = [];
        foreach ($rows as $row) {
            $other = $row['blocker_id'] === (string) $user->id ? $row['blocked_id'] : $row['blocker_id'];
            $ids[(string) $other] = true;
        }

        return $ids;
    }

    /**
     * The blocks this user placed, newest first, with what the settings list shows about each person.
     *
     * @return list<UserBlock>
     */
    public function findByBlocker(User $blocker): array
    {
        return $this->createQueryBuilder('b')
            ->addSelect('blocked', 'blocked_profile', 'blocked_picture')
            ->join('b.blocked', 'blocked')
            ->join('blocked.profile', 'blocked_profile')
            ->leftJoin('blocked.profilePicture', 'blocked_picture')
            ->where('b.blocker = :blocker')
            ->setParameter('blocker', $blocker)
            ->orderBy('b.creationDatetime', 'DESC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** A closed account keeps none of its blocks, either way: there is nobody left to protect or hide. */
    public function deleteForUser(User $user): void
    {
        $this->getEntityManager()
            ->createQuery('DELETE FROM App\Entity\User\Relation\UserBlock b WHERE b.blocker = :user OR b.blocked = :user')
            ->setParameter('user', $user)
            ->execute();
    }
}
