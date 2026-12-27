<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\BandSpace\MembershipStatus;
use App\Enum\BandSpace\Role;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BandSpaceMembership>
 */
class BandSpaceMembershipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BandSpaceMembership::class);
    }

    public function findMembership(BandSpace $bandSpace, User $user): ?BandSpaceMembership
    {
        return $this->createQueryBuilder('m')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.user = :user')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('user', $user)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * The same membership, found from the id in a URI rather than from an already loaded BandSpace.
     *
     * For a validator, which runs before any provider or processor has resolved the space and has no
     * uriVariables of its own. The space is joined and selected so reading it back costs nothing.
     */
    public function findMembershipByBandSpaceId(string $bandSpaceId, User $user): ?BandSpaceMembership
    {
        return $this->createQueryBuilder('m')
            ->addSelect('band_space')
            ->join('m.bandSpace', 'band_space')
            ->where('band_space.id = :bandSpaceId')
            ->andWhere('m.user = :user')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpaceId', $bandSpaceId)
            ->setParameter('user', $user)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function isMember(BandSpace $bandSpace, User $user): bool
    {
        $result = $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.user = :user')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('user', $user)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getSingleScalarResult();

        return $result > 0;
    }

    /**
     * @return BandSpaceMembership[]
     */
    public function findByBandSpace(BandSpace $bandSpace, bool $includeInactive = false): array
    {
        // Instruments and the profile come along because every caller that lists members prints them
        // and names them (#1118), so leaving them lazy would cost one query per member on a roster.
        $qb = $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->addSelect('u')
            ->innerJoin('u.profile', 'up')
            ->addSelect('up')
            ->leftJoin('m.instruments', 'i')
            ->addSelect('i')
            ->where('m.bandSpace = :bandSpace')
            ->setParameter('bandSpace', $bandSpace)
            ->orderBy('m.creationDatetime', 'ASC');

        if (!$includeInactive) {
            $qb->andWhere('m.status = :status')
                ->setParameter('status', MembershipStatus::Active);
        }

        return $qb->getQuery()->getResult();
    }

    public function findOneByIdAndBandSpace(string $id, BandSpace $bandSpace): ?BandSpaceMembership
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->addSelect('u')
            ->where('m.id = :id')
            ->andWhere('m.bandSpace = :bandSpace')
            ->setParameter('id', $id)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countAdmins(BandSpace $bandSpace): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.role = :role')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('role', Role::Admin)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * The active admins of a band space. The user comes along because the caller notifies them, and
     * leaving it lazy would cost one query per admin.
     *
     * @return BandSpaceMembership[]
     */
    public function findActiveAdmins(BandSpace $bandSpace): array
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->addSelect('u')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.role = :role')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('role', Role::Admin)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getResult();
    }

    /**
     * Ids only: the caller runs after the request's flush and must not hydrate a User (#985).
     *
     * @return list<string>
     */
    public function findActiveUserIdsByBandSpaceId(string $bandSpaceId): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('IDENTITY(m.user) AS user_id')
            ->where('m.bandSpace = :bandSpaceId')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpaceId', $bandSpaceId)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['user_id'], $rows));
    }

    /**
     * The active memberships' ids, in roster order: all the agenda feed needs to count who has not
     * answered yet, without hydrating a roster per request.
     *
     * @return list<string>
     */
    public function findActiveIdsByBandSpace(BandSpace $bandSpace): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('m.id AS id')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('status', MembershipStatus::Active)
            ->orderBy('m.creationDatetime', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['id'], $rows));
    }

    public function countActiveMembers(BandSpace $bandSpace): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.status = :status')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Every space the user still belongs to, for the account-deletion sweep. The space comes along
     * because the caller reads and writes it for each membership.
     *
     * @return BandSpaceMembership[]
     */
    public function findActiveByUser(User $user): array
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.bandSpace', 'bs')
            ->addSelect('bs')
            ->where('m.user = :user')
            ->andWhere('m.status = :status')
            ->setParameter('user', $user)
            ->setParameter('status', MembershipStatus::Active)
            ->orderBy('m.creationDatetime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The active member who has been in the space the longest, ignoring one of them.
     *
     * Used to pick the successor when the last admin disappears. Ordered by join date and then by id so
     * two members who joined within the same second still resolve to one and the same successor: the
     * column is a DATETIME, and a batch of invitations accepted at registration writes identical values.
     */
    public function findLongestStandingActiveMemberExcept(BandSpace $bandSpace, BandSpaceMembership $excluded): ?BandSpaceMembership
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->addSelect('u')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.status = :status')
            ->andWhere('m.id != :excludedId')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('status', MembershipStatus::Active)
            ->setParameter('excludedId', (string) $excluded->id)
            ->orderBy('m.creationDatetime', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Which of these band spaces the user is still an active member of.
     *
     * One query for a whole notification page: read-time enrichment refreshes band space data as it
     * stands right now, so it may only do that for the spaces the reader can still open.
     *
     * @param string[] $bandSpaceIds
     * @return array<string, true> band space id => true, for an isset() lookup at the call site
     */
    public function findActiveBandSpaceIdsForUser(User $user, array $bandSpaceIds): array
    {
        if ($bandSpaceIds === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('m')
            ->select('IDENTITY(m.bandSpace) AS band_space_id')
            ->where('m.user = :user')
            ->andWhere('m.bandSpace IN (:bandSpaceIds)')
            ->andWhere('m.status = :status')
            ->setParameter('user', $user)
            ->setParameter('bandSpaceIds', $bandSpaceIds)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getArrayResult();

        $activeIds = [];
        foreach ($rows as $row) {
            $activeIds[(string) $row['band_space_id']] = true;
        }

        return $activeIds;
    }

    public function findMembershipIncludingInactive(BandSpace $bandSpace, User $user): ?BandSpaceMembership
    {
        return $this->createQueryBuilder('m')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('m.user = :user')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('user', $user)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Every membership these users ever held in the space, former ones included: a song keeps naming
     * a singer who left (#1055).
     *
     * @param list<string> $userIds
     *
     * @return BandSpaceMembership[]
     */
    public function findByBandSpaceIdAndUserIds(string $bandSpaceId, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->addSelect('u')
            ->innerJoin('u.profile', 'up')
            ->addSelect('up')
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('u.id IN (:userIds)')
            ->setParameter('bandSpace', $bandSpaceId)
            ->setParameter('userIds', $userIds)
            ->getQuery()
            ->getResult();
    }

    /**
     * What every member the space ever had is called there, keyed by user id. Former members are
     * included so a task or a file keeps naming its author after they leave. Scalars only: a User
     * drags three profile tables along when hydrated (#730).
     *
     * @param string $deletedName what a closed account reads as, in the reader's locale
     *
     * @return array<string, string>
     */
    public function findDisplayNamesByUserId(string $bandSpaceId, string $deletedName): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('u.id AS userId', 'u.username', 'u.deletionDatetime', 'm.stageName', 'p.displayName AS profileName', 'p.isPublic AS profileIsPublic')
            ->innerJoin('m.user', 'u')
            ->innerJoin('u.profile', 'p')
            ->where('m.bandSpace = :bandSpace')
            ->setParameter('bandSpace', $bandSpaceId)
            ->getQuery()
            ->getArrayResult();

        $names = [];
        foreach ($rows as $row) {
            $names[(string) $row['userId']] = BandSpaceMembership::nameFor(
                $row['stageName'],
                $row['username'],
                $row['deletionDatetime'] !== null,
                $row['profileName'],
                (bool) $row['profileIsPublic'],
                $deletedName,
            );
        }

        return $names;
    }

    /**
     * Everybody a chat poll may name, former members included since a closed poll keeps their votes
     * (#1644), in the order they joined. Scalars only, as findDisplayNamesByUserId().
     *
     * @return list<array{membershipId: string, userId: string, username: string, isDeleted: bool, isActive: bool, profilePictureName: string|null}>
     */
    public function findChatPollRoster(string $bandSpaceId): array
    {
        $rows = $this->createQueryBuilder('m')
            ->select('m.id AS membershipId', 'm.status', 'u.id AS userId', 'u.username', 'u.deletionDatetime', 'picture.imageName AS profilePictureName')
            ->innerJoin('m.user', 'u')
            ->leftJoin('u.profilePicture', 'picture')
            ->where('m.bandSpace = :bandSpace')
            ->setParameter('bandSpace', $bandSpaceId)
            ->orderBy('m.creationDatetime', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): array => [
            'membershipId' => (string) $row['membershipId'],
            'userId' => (string) $row['userId'],
            'username' => $row['username'],
            'isDeleted' => $row['deletionDatetime'] !== null,
            'isActive' => $row['status'] === MembershipStatus::Active,
            'profilePictureName' => $row['profilePictureName'],
        ], $rows));
    }

    /**
     * Every membership that chose a stage name, with its user, for the display name audit.
     *
     * @return BandSpaceMembership[]
     */
    public function findWithStageName(): array
    {
        return $this->createQueryBuilder('m')
            ->innerJoin('m.user', 'u')
            ->addSelect('u')
            ->where('m.stageName IS NOT NULL')
            ->orderBy('u.username', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
