<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceMembership;
use App\Entity\User;
use App\Enum\BandSpace\MembershipStatus;
use App\Enum\User\ClientPlatform;
use App\Repository\User\Relation\UserBlockRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements UserLoaderInterface
{
    /**
     * When a member was last seen. A refresh token renews itself for months without a login, so the last login alone
     * would call an active member inactive (#1024); it stands in only for an account whose activity was never recorded.
     */
    private const string LAST_SEEN = 'COALESCE(user.lastActivityDatetime, user.lastLoginDatetime)';

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * @param string[] $userIds
     * @return User[]
     */
    public function findActiveBandSpaceMembersByIds(BandSpace $bandSpace, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return $this->createQueryBuilder('u')
            ->innerJoin(BandSpaceMembership::class, 'm', 'WITH', 'm.user = u')
            ->where('u.id IN (:userIds)')
            ->andWhere('m.bandSpace = :bandSpace')
            ->andWhere('m.status = :status')
            ->setParameter('userIds', $userIds)
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('status', MembershipStatus::Active)
            ->getQuery()
            ->getResult();
    }

    public function findByTokenAndLimitDatetime(
        string $token,
        \DateTime $limitDatetime = new \DateTime(User::PASSWORD_RESET_LIFETIME_MINUTES . ' minutes ago')
    ): ?User
    {
        return $this->createQueryBuilder('user')
            ->where('user.token = :token')
            ->andWhere('user.resetRequestDatetime > :limit_datetime')
            ->setParameter('token', $token)
            ->setParameter('limit_datetime', $limitDatetime)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Will be deprecated in the future, the correct method is "loadUserByIdentifier"
     * @throws NonUniqueResultException
     */
    public function loadUserByUsername(string $username): ?User
    {
        return $this->findOneByEmailOrLogin($username);
    }

    /**
     * Whether $name is the username of somebody other than $owner, case insensitive as the column's
     * collation compares. A chosen name equal to another user's handle passes for that user (#1118).
     */
    public function isUsernameOfAnotherUser(string $name, ?User $owner): bool
    {
        $namesake = $this->findOneBy(['username' => $name]);

        return $namesake instanceof User && $namesake->id !== $owner?->id;
    }

    /**
     * @throws NonUniqueResultException
     */
    public function loadUserByIdentifier(string $identifier): ?User
    {
        return $this->findOneByEmailOrLogin($identifier);
    }

    /**
     * @throws NonUniqueResultException
     */
    public function findOneByEmailOrLogin(string $login): ?User
    {
        return $this->createQueryBuilder('user')
            ->where('user.email = :login')
            ->orWhere('user.username = :login')
            ->setParameter('login', $login)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** The DQL twin of User::isPubliclyVisible(), for queries that list other users' content. */
    public static function publiclyVisible(string $alias): string
    {
        return sprintf('%1$s.deletionDatetime IS NULL AND %1$s.suspensionDatetime IS NULL', $alias);
    }

    /**
     *
     * @return int|mixed|string
     */

    public function searchByUserName(string $username, User $viewer, int $limit = 15): mixed
    {
        return $this->createQueryBuilder('user')
            ->where('user.username LIKE :search')
            ->andWhere(self::publiclyVisible('user'))
            ->andWhere(UserBlockRepository::notBlockedEitherWay('user', 'viewer'))
            ->setParameter('search', $username . '%')
            ->setParameter('viewer', $viewer)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findOneById(string $id): ?User
    {
        return $this->find($id);
    }

    /**
     * Admin lookup by username or email, for the back office user screen.
     *
     * Includes deleted accounts, unlike searchByUserName above: an admin looking into a report needs
     * to find an account that has since been closed, and DeleteAccountProcedure anonymises rather
     * than removing, so the row is still there to find.
     *
     * The search term has its LIKE wildcards escaped, or a lone `%` would list the whole user base
     * through an endpoint that is meant to answer a question about one person.
     *
     * @return Paginator<User>
     */
    public function searchForAdmin(string $search, int $offset, int $limit): Paginator
    {
        $queryBuilder = $this->createQueryBuilder('u')
            // profilePicture is the owning side of a nullable OneToOne, so it is genuinely lazy and
            // every row would otherwise fetch its own when the builder reads the avatar. To-one, so
            // the join multiplies nothing.
            ->select('u, profilePicture')
            ->leftJoin('u.profilePicture', 'profilePicture')
            ->where('u.username LIKE :search OR u.email LIKE :search')
            ->setParameter('search', '%' . addcslashes($search, '%_\\') . '%')
            ->orderBy('u.username', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit);

        return new Paginator($queryBuilder->getQuery(), fetchJoinCollection: false);
    }

    /**
     * @return User[]
     */
    public function findInactiveUsersSince(\DateTimeImmutable $cutoffDate, int $limit = 0): array
    {
        $qb = $this->createQueryBuilder('user')
            ->addSelect(self::LAST_SEEN . ' AS HIDDEN lastSeen')
            ->where('user.confirmationDatetime IS NOT NULL')
            ->andWhere(self::LAST_SEEN . ' < :cutoff')
            ->setParameter('cutoff', $cutoffDate)
            ->orderBy('lastSeen', 'ASC');

        if ($limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Find users who registered but never confirmed their email.
     *
     * @return User[]
     */
    public function findUsersWithUnconfirmedEmail(\DateTimeImmutable $registeredBefore, int $limit = 0): array
    {
        $qb = $this->createQueryBuilder('user')
            ->where('user.confirmationDatetime IS NULL')
            ->andWhere('user.deletionDatetime IS NULL')
            ->andWhere('user.creationDatetime < :registeredBefore')
            ->setParameter('registeredBefore', $registeredBefore)
            ->orderBy('user.creationDatetime', 'ASC');

        if ($limit > 0) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Count users registered within a date range.
     */
    public function countRegistrationsSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where('user.creationDatetime >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Count the members seen since a date.
     */
    public function countUsersSeenSince(\DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where(self::LAST_SEEN . ' >= :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Count total confirmed users.
     */
    public function countTotalUsers(): int
    {
        return (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where('user.confirmationDatetime IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Count unconfirmed accounts.
     */
    public function countUnconfirmedAccounts(): int
    {
        return (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where('user.confirmationDatetime IS NULL')
            ->andWhere('user.token IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Calculate retention rate for users registered N days ago.
     * Returns the percentage of users seen again after they registered.
     */
    public function calculateRetentionRate(int $daysAgo): ?float
    {
        $registrationStart = new \DateTimeImmutable("-{$daysAgo} days midnight");
        $registrationEnd = new \DateTimeImmutable("-" . ($daysAgo - 1) . " days midnight");

        // Count users registered on that day
        $totalRegistered = (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where('user.creationDatetime >= :start')
            ->andWhere('user.creationDatetime < :end')
            ->andWhere('user.confirmationDatetime IS NOT NULL')
            ->setParameter('start', $registrationStart)
            ->setParameter('end', $registrationEnd)
            ->getQuery()
            ->getSingleScalarResult();

        if ($totalRegistered === 0) {
            return null;
        }

        // Count users seen again after they registered
        $retained = (int) $this->createQueryBuilder('user')
            ->select('COUNT(user.id)')
            ->where('user.creationDatetime >= :start')
            ->andWhere('user.creationDatetime < :end')
            ->andWhere('user.confirmationDatetime IS NOT NULL')
            ->andWhere(self::LAST_SEEN . ' > user.creationDatetime')
            ->setParameter('start', $registrationStart)
            ->setParameter('end', $registrationEnd)
            ->getQuery()
            ->getSingleScalarResult();

        return round(($retained / $totalRegistered) * 100, 1);
    }

    /**
     * Find registrations with profile completion info within a date range.
     *
     * @return array<int, array{user: User, profile_completion: int}>
     */
    public function findRecentRegistrationsWithCompletion(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 10): array
    {
        $users = $this->createQueryBuilder('user')
            ->select('user, profile, profilePicture')
            ->join('user.profile', 'profile')
            ->leftJoin('user.profilePicture', 'profilePicture')
            ->where('user.confirmationDatetime IS NOT NULL')
            ->andWhere('user.creationDatetime >= :from')
            ->andWhere('user.creationDatetime < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->orderBy('user.creationDatetime', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($users as $user) {
            $result[] = [
                'user' => $user,
                'profile_completion' => $this->calculateProfileCompletion($user),
            ];
        }

        return $result;
    }

    /**
     * Find users registered within a date range with empty profiles (no avatar AND empty bio).
     *
     * @return array<int, array{user: User, profile_completion: int}>
     */
    public function findRecentEmptyProfiles(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 10): array
    {
        $users = $this->createQueryBuilder('user')
            ->select('user, profile')
            ->join('user.profile', 'profile')
            ->where('user.creationDatetime >= :from')
            ->andWhere('user.creationDatetime < :to')
            ->andWhere('user.confirmationDatetime IS NOT NULL')
            ->andWhere('user.profilePicture IS NULL')
            ->andWhere('profile.bio IS NULL OR profile.bio = :emptyBio')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setParameter('emptyBio', '')
            ->orderBy('user.creationDatetime', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($users as $user) {
            $result[] = [
                'user' => $user,
                'profile_completion' => $this->calculateProfileCompletion($user),
            ];
        }

        return $result;
    }

    /**
     * Calculate profile completion percentage for a user.
     */
    private function calculateProfileCompletion(User $user): int
    {
        $score = 0;
        $maxScore = 5;

        // Has profile picture (20%)
        if ($user->profilePicture instanceof \App\Entity\Image\UserProfilePicture) {
            $score++;
        }

        $profile = $user->profile;

        // Has bio (20%)
        if ($profile->bio !== null && $profile->bio !== '') {
            $score++;
        }

        // Has display name (20%)
        if ($profile->displayName !== null && $profile->displayName !== '') {
            $score++;
        }

        // Has location (20%)
        if ($profile->location !== null && $profile->location !== '') {
            $score++;
        }

        // Has cover picture (20%)
        if ($profile->coverPicture instanceof \App\Entity\Image\UserProfileCoverPicture) {
            $score++;
        }

        return (int) round(($score / $maxScore) * 100);
    }

    /**
     * Count registrations grouped by date within a range.
     *
     * @return array<int, array{date_label: string, count: int}>
     */
    public function countRegistrationsByDate(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $result = $conn->executeQuery(
            'SELECT DATE(creation_datetime) AS date_label, COUNT(id) AS count
             FROM fos_user
             WHERE creation_datetime >= :from AND creation_datetime < :to
             GROUP BY DATE(creation_datetime)
             ORDER BY date_label ASC',
            ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]
        );

        return array_map(
            fn (array $row): array => ['date_label' => $row['date_label'], 'count' => (int) $row['count']],
            $result->fetchAllAssociative()
        );
    }

    /**
     * Registrations per day and per platform (web, ios, android, unknown_app).
     *
     * @return array<int, array{date_label: string, segment: string, count: int}>
     */
    public function countRegistrationsByDateAndPlatform(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->countRegistrationsByDateAnd('registration_platform', $from, $to);
    }

    /**
     * Registrations per day and per method (password, google, apple).
     *
     * @return array<int, array{date_label: string, segment: string, count: int}>
     */
    public function countRegistrationsByDateAndMethod(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->countRegistrationsByDateAnd('registration_method', $from, $to);
    }

    /**
     * Registrations per day and per language the account was created in (#1371).
     *
     * @return array<int, array{date_label: string, segment: string, count: int}>
     */
    public function countRegistrationsByDateAndLocale(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->countRegistrationsByDateAnd('registration_locale', $from, $to);
    }

    /**
     * Web registrations per day and per source (#1369): the campaign's utm_source, else the referring site's host,
     * else `(direct)`, which no recorded value can be since neither allows parentheses. The apps record no
     * campaign, so counting them would only inflate `(direct)`.
     *
     * @return array<int, array{date_label: string, segment: string, count: int}>
     */
    public function countRegistrationsByDateAndSource(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        // `(direct)` is matched by DIRECT_SOURCE in assets/js/views/Admin/UserDashboard.vue.
        return $this->countRegistrationsByDateAnd("COALESCE(registration_utm_source, registration_referrer_host, '(direct)')", $from, $to, ClientPlatform::Web);
    }

    /**
     * The campaigns sign-ups came from (#1369), one row per utm_campaign, utm_source and utm_medium recorded
     * together, most sign-ups first. A sign-up without any of the three is left out.
     *
     * @return list<array{campaign: ?string, source: ?string, medium: ?string, count: int}>
     */
    public function countRegistrationsByCampaign(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit): array
    {
        /** @var list<array{campaign: ?string, source: ?string, medium: ?string, registrations: int|string}> $rows */
        $rows = $this->createQueryBuilder('user')
            ->select('user.registrationUtmCampaign AS campaign', 'user.registrationUtmSource AS source', 'user.registrationUtmMedium AS medium', 'COUNT(user.id) AS registrations')
            ->where('user.creationDatetime >= :from')
            ->andWhere('user.creationDatetime < :to')
            ->andWhere('user.registrationUtmCampaign IS NOT NULL OR user.registrationUtmSource IS NOT NULL OR user.registrationUtmMedium IS NOT NULL')
            ->groupBy('user.registrationUtmCampaign')
            ->addGroupBy('user.registrationUtmSource')
            ->addGroupBy('user.registrationUtmMedium')
            ->orderBy('registrations', 'DESC')
            ->addOrderBy('user.registrationUtmCampaign')
            ->addOrderBy('user.registrationUtmSource')
            ->addOrderBy('user.registrationUtmMedium')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        return array_map(
            fn (array $row): array => ['campaign' => $row['campaign'], 'source' => $row['source'], 'medium' => $row['medium'], 'count' => (int) $row['registrations']],
            $rows
        );
    }

    /**
     * @param literal-string $segment the SQL naming the segment of each account
     * @param ClientPlatform|null $platform only the accounts created there, or all of them
     *
     * @return array<int, array{date_label: string, segment: string, count: int}>
     */
    private function countRegistrationsByDateAnd(string $segment, \DateTimeImmutable $from, \DateTimeImmutable $to, ?ClientPlatform $platform = null): array
    {
        $parameters = ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
        $platformFilter = '';
        if ($platform instanceof ClientPlatform) {
            $platformFilter = 'AND registration_platform = :platform';
            $parameters['platform'] = $platform->value;
        }

        $result = $this->getEntityManager()->getConnection()->executeQuery(
            "SELECT DATE(creation_datetime) AS date_label, $segment AS segment, COUNT(id) AS count
             FROM fos_user
             WHERE creation_datetime >= :from AND creation_datetime < :to $platformFilter
             GROUP BY DATE(creation_datetime), $segment
             ORDER BY date_label ASC, segment ASC",
            $parameters
        );

        return array_map(
            fn (array $row): array => ['date_label' => $row['date_label'], 'segment' => $row['segment'], 'count' => (int) $row['count']],
            $result->fetchAllAssociative()
        );
    }

    /**
     * Count the members last seen on each date within a range, by self::LAST_SEEN.
     *
     * @return array<int, array{date_label: string, count: int}>
     */
    public function countUsersLastSeenByDate(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $result = $conn->executeQuery(
            'SELECT DATE(last_seen) AS date_label, COUNT(id) AS count
             FROM (SELECT id, COALESCE(last_activity_datetime, last_login_datetime) AS last_seen FROM fos_user) AS seen
             WHERE last_seen >= :from AND last_seen < :to
             GROUP BY DATE(last_seen)
             ORDER BY date_label ASC',
            ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]
        );

        return array_map(
            fn (array $row): array => ['date_label' => $row['date_label'], 'count' => (int) $row['count']],
            $result->fetchAllAssociative()
        );
    }

    /**
     * Get profile completion statistics for users registered within a date range.
     *
     * @return array{avg_percent: float, total: int, levels: array{empty: int, basic: int, complete: int}}
     */
    public function getProfileCompletionStats(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $users = $this->createQueryBuilder('user')
            ->select('user, profile, profilePicture, coverPicture')
            ->join('user.profile', 'profile')
            ->leftJoin('user.profilePicture', 'profilePicture')
            ->leftJoin('profile.coverPicture', 'coverPicture')
            ->where('user.creationDatetime >= :from')
            ->andWhere('user.creationDatetime < :to')
            ->andWhere('user.confirmationDatetime IS NOT NULL')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();

        $total = count($users);
        if ($total === 0) {
            return ['avg_percent' => 0, 'total' => 0, 'levels' => ['empty' => 0, 'basic' => 0, 'complete' => 0]];
        }

        $totalPercent = 0;
        $levels = ['empty' => 0, 'basic' => 0, 'complete' => 0];

        foreach ($users as $user) {
            $completion = $this->calculateProfileCompletion($user);
            $totalPercent += $completion;

            if ($completion <= 20) {
                $levels['empty']++;
            } elseif ($completion < 80) {
                $levels['basic']++;
            } else {
                $levels['complete']++;
            }
        }

        return [
            'avg_percent' => round($totalPercent / $total, 1),
            'total' => $total,
            'levels' => $levels,
        ];
    }

    /**
     * Every account that chose a profile name, with the profile, for the display name audit.
     *
     * @return User[]
     */
    public function findWithProfileName(): array
    {
        return $this->createQueryBuilder('u')
            ->innerJoin('u.profile', 'p')
            ->addSelect('p')
            ->where('p.displayName IS NOT NULL')
            ->orderBy('u.username', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
