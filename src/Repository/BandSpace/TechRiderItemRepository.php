<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use App\Entity\BandSpace\TechRiderItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TechRiderItem>
 */
class TechRiderItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TechRiderItem::class);
    }

    /**
     * Scoped by rider so an item id from another rider resolves to null rather than
     * granting access.
     */
    public function findOneByIdAndRider(string $id, TechRider $techRider): ?TechRiderItem
    {
        return $this->createQueryBuilder('s')
            ->where('s.id = :id')
            ->andWhere('s.techRider = :techRider')
            ->setParameter('id', $id)
            ->setParameter('techRider', $techRider)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * An item of any rider of the space, archived ones included: an id from another space resolves to
     * null. Loaded with everything a copy reads, its rows and its file; an item holds one kind of row
     * or the other, so the two joins never multiply.
     */
    public function findOneToCopy(string $id, BandSpace $bandSpace): ?TechRiderItem
    {
        return $this->createQueryBuilder('s')
            ->addSelect('patchRows', 'backlineRows', 'file', 'fileVersion')
            ->innerJoin('s.techRider', 'rider')
            ->leftJoin('s.patchRows', 'patchRows')
            ->leftJoin('s.backlineRows', 'backlineRows')
            ->leftJoin('s.file', 'file')
            ->leftJoin('file.currentVersion', 'fileVersion')
            ->where('s.id = :id')
            ->andWhere('rider.bandSpace = :bandSpace')
            ->setParameter('id', $id)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return TechRiderItem[]
     */
    public function findByRider(TechRider $techRider): array
    {
        return $this->createQueryBuilder('s')
            ->where('s.techRider = :techRider')
            ->setParameter('techRider', $techRider)
            ->orderBy('s.position', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Moves the rows revision on, only from the one a save was built on. One statement rather than a
     * read then a write: it locks the row until the transaction ends, so a second save of the same
     * revision waits, then matches nothing. The DQL skips the identity map, so the loaded item is set
     * by hand, for the response; the flush writes the same value.
     *
     * @return bool whether the stored revision was the one given
     */
    public function incrementRowsRevision(TechRiderItem $item, int $readRevision): bool
    {
        $updated = $this->getEntityManager()
            ->createQuery('UPDATE App\Entity\BandSpace\TechRiderItem i SET i.rowsRevision = i.rowsRevision + 1 WHERE i.id = :id AND i.rowsRevision = :revision')
            ->setParameter('id', $item->id)
            ->setParameter('revision', $readRevision)
            ->execute();

        if ($updated !== 1) {
            return false;
        }
        $item->rowsRevision = $readRevision + 1;

        return true;
    }

    public function nextPosition(TechRider $techRider): int
    {
        $max = $this->createQueryBuilder('s')
            ->select('MAX(s.position)')
            ->where('s.techRider = :techRider')
            ->setParameter('techRider', $techRider)
            ->getQuery()
            ->getSingleScalarResult();

        return $max === null ? 0 : ((int) $max) + 1;
    }

    /**
     * @param list<string> $riderIds
     * @return array<string, int> item count keyed by rider id
     */
    public function countByRiders(array $riderIds): array
    {
        if ($riderIds === []) {
            return [];
        }

        /** @var array<int, array{riderId: string, total: int}> $rows */
        $rows = $this->createQueryBuilder('s')
            ->select('IDENTITY(s.techRider) AS riderId, COUNT(s.id) AS total')
            ->where('s.techRider IN (:riderIds)')
            ->setParameter('riderIds', $riderIds)
            ->groupBy('s.techRider')
            ->getQuery()
            ->getResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['riderId']] = (int) $row['total'];
        }

        return $counts;
    }
}
