<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\TechRider;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TechRider>
 */
class TechRiderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TechRider::class);
    }

    /**
     * @return TechRider[]
     */
    public function findByBandSpace(BandSpace $bandSpace, bool $archivedOnly = false): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('author')
            ->leftJoin('r.createdBy', 'author')
            ->where('r.bandSpace = :bandSpace')
            ->andWhere($archivedOnly ? 'r.archiveDatetime IS NOT NULL' : 'r.archiveDatetime IS NULL')
            ->setParameter('bandSpace', $bandSpace)
            ->orderBy('r.creationDatetime', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Direct id lookup does NOT filter archived riders: an archived rider still has to
     * be readable so it can be restored or duplicated into next year's.
     */
    public function findOneByIdAndBandSpace(string $id, BandSpace $bandSpace): ?TechRider
    {
        // Items are fetch-joined because every caller of this method builds the full rider,
        // so leaving them lazy just moves the query. Their file and its current version come
        // too, otherwise a document item costs two more queries each, which is the fan-out
        // this join exists to avoid. Same for patch rows, where the fan-out is per item rather
        // than per row. Backline rows the same: an item holds one kind of row or the other, so the
        // two joins never multiply. Doctrine orders each fetch-joined collection by its
        // #[ORM\OrderBy], but only when this query fills it: one already in memory keeps its
        // own order, so the builders still sort.
        return $this->createQueryBuilder('r')
            ->addSelect('author', 'items', 'file', 'fileVersion', 'patchRows', 'backlineRows')
            ->leftJoin('r.createdBy', 'author')
            ->leftJoin('r.items', 'items')
            ->leftJoin('items.file', 'file')
            ->leftJoin('file.currentVersion', 'fileVersion')
            ->leftJoin('items.patchRows', 'patchRows')
            ->leftJoin('items.backlineRows', 'backlineRows')
            ->where('r.id = :id')
            ->andWhere('r.bandSpace = :bandSpace')
            ->setParameter('id', $id)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Which of these riders an activity line may still link to (#1354): an archived one opens under its banner.
     *
     * @param string[] $ids
     *
     * @return string[]
     */
    public function findIdsStillOpenable(BandSpace $bandSpace, array $ids): array
    {
        return $this->createQueryBuilder('r')
            ->select('r.id')
            ->where('r.bandSpace = :bandSpace')
            ->andWhere('r.id IN (:ids)')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getSingleColumnResult();
    }
}
