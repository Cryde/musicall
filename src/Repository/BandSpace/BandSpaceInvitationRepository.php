<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceInvitation;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\BandSpace\InvitationStatus;
use App\Enum\BandSpace\MembershipStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Clock\ClockInterface;

/**
 * @extends ServiceEntityRepository<BandSpaceInvitation>
 */
class BandSpaceInvitationRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($registry, BandSpaceInvitation::class);
    }

    /**
     * @return BandSpaceInvitation[]
     */
    public function findPendingByBandSpace(BandSpace $bandSpace): array
    {
        return $this->createPendingQueryBuilder()
            ->andWhere('i.bandSpace = :bandSpace')
            ->setParameter('bandSpace', $bandSpace)
            ->orderBy('i.creationDatetime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findPendingByToken(string $token): ?BandSpaceInvitation
    {
        return $this->createPendingQueryBuilder()
            ->andWhere('i.token = :token')
            ->setParameter('token', $token)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Bulk lookup by token (any status) - used to resolve live invitation status
     * for the notification feed in one query.
     *
     * @param string[] $tokens
     * @return BandSpaceInvitation[]
     */
    public function findByTokens(array $tokens): array
    {
        if ($tokens === []) {
            return [];
        }

        return $this->createQueryBuilder('i')
            ->where('i.token IN (:tokens)')
            ->setParameter('tokens', $tokens)
            ->getQuery()
            ->getResult();
    }

    public function findPendingByEmailAndBandSpace(string $email, BandSpace $bandSpace): ?BandSpaceInvitation
    {
        return $this->createPendingQueryBuilder()
            ->andWhere('i.email = :email')
            ->andWhere('i.bandSpace = :bandSpace')
            ->setParameter('email', $email)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return BandSpaceInvitation[]
     */
    public function findPendingByEmail(string $email): array
    {
        return $this->createPendingQueryBuilder()
            ->andWhere('i.email = :email')
            ->setParameter('email', $email)
            ->getQuery()
            ->getResult();
    }

    /**
     * Same recipient rule as accept; the email column's collation is case insensitive, like accept's comparison.
     *
     * @return list<BandSpaceInvitation>
     */
    public function findAcceptableBy(User $user): array
    {
        return $this->createPendingQueryBuilder()
            ->addSelect('bandSpace', 'inviter')
            ->innerJoin('i.bandSpace', 'bandSpace')
            ->innerJoin('i.invitedBy', 'inviter')
            ->andWhere('i.existingUser = :user OR (i.existingUser IS NULL AND i.email = :email)')
            ->andWhere('bandSpace.deletionScheduledDatetime IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM ' . BandSpaceMembership::class . ' membership'
                . ' WHERE membership.bandSpace = bandSpace AND membership.user = :user AND membership.status = :active)')
            ->setParameter('user', $user)
            ->setParameter('email', $user->email)
            ->setParameter('active', MembershipStatus::Active)
            ->orderBy('i.creationDatetime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return BandSpaceInvitation[]
     */
    public function findExpiredPending(): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.status = :pendingStatus')
            ->andWhere('i.expirationDatetime <= :now')
            ->setParameter('pendingStatus', InvitationStatus::Pending)
            ->setParameter('now', $this->clock->now())
            ->getQuery()
            ->getResult();
    }

    public function findOneByIdAndBandSpace(string $id, BandSpace $bandSpace): ?BandSpaceInvitation
    {
        return $this->createQueryBuilder('i')
            ->where('i.id = :id')
            ->andWhere('i.bandSpace = :bandSpace')
            ->setParameter('id', $id)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** An invitation is no longer pending from the second it expires, see findExpiredPending(). */
    private function createPendingQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('i')
            ->where('i.status = :status')
            ->andWhere('i.expirationDatetime > :now')
            ->setParameter('status', InvitationStatus::Pending)
            ->setParameter('now', $this->clock->now());
    }
}
