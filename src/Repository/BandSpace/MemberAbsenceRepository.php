<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\MemberAbsence;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MemberAbsence>
 */
class MemberAbsenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MemberAbsence::class);
    }

    /**
     * Every absence in the band whose range intersects [$from, $to]. Both bounds are inclusive, so an
     * absence that merely touches the edge of the window is in it.
     *
     * @return MemberAbsence[]
     */
    public function findOverlappingForBand(BandSpace $bandSpace, DateTimeInterface $from, DateTimeInterface $to): array
    {
        return $this->overlapping($this->withMember(), $bandSpace, $from, $to)
            ->orderBy('a.startDate', 'ASC')
            ->addOrderBy('a.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Who is away on these days, both included, as `Y-m-d` strings. Scalars only: a User hydrated brings three
     * profile tables along (#730), and the chat reads this for every page that holds a date poll (#1646).
     *
     * @return list<array{membershipId: string, startDate: string, endDate: string}>
     */
    public function findRangesByBandSpace(string $bandSpaceId, string $from, string $to): array
    {
        $ranges = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.member) AS membershipId', 'a.startDate', 'a.endDate')
            ->innerJoin('a.member', 'm');
        $rows = $this->overlapping($ranges, $bandSpaceId, $from, $to)
            ->getQuery()
            ->getArrayResult();

        return array_values(array_map(static fn (array $row): array => [
            'membershipId' => (string) $row['membershipId'],
            'startDate' => $row['startDate']->format('Y-m-d'),
            'endDate' => $row['endDate']->format('Y-m-d'),
        ], $rows));
    }

    private function overlapping(QueryBuilder $absences, BandSpace|string $bandSpace, DateTimeInterface|string $from, DateTimeInterface|string $to): QueryBuilder
    {
        return $absences
            ->where('m.bandSpace = :bandSpace')
            ->andWhere('a.startDate <= :to')
            ->andWhere('a.endDate >= :from')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('from', $from)
            ->setParameter('to', $to);
    }

    /**
     * Every reader needs the member and their user on each row, because the display name and the
     * avatar are always rendered. One proxy load per absence would undo the point of the query.
     */
    private function withMember(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->addSelect('m', 'u', 'up')
            ->innerJoin('a.member', 'm')
            ->innerJoin('m.user', 'u')
            ->innerJoin('u.profile', 'up');
    }

    public function findOneByIdAndBandSpace(string $id, BandSpace $bandSpace): ?MemberAbsence
    {
        return $this->withMember()
            ->where('a.id = :id')
            ->andWhere('m.bandSpace = :bandSpace')
            ->setParameter('id', $id)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
