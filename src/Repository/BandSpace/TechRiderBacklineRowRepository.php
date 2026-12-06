<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\TechRiderBacklineRow;
use App\Entity\BandSpace\TechRiderItem;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TechRiderBacklineRow>
 */
class TechRiderBacklineRowRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TechRiderBacklineRow::class);
    }

    /**
     * @return TechRiderBacklineRow[] in position order
     */
    public function findByItem(TechRiderItem $item): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.item = :item')
            ->setParameter('item', $item)
            ->orderBy('r.position', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Bulk DQL, as TechRiderPatchRowRepository::deleteByItem and for the same reasons: a save replaces
     * the whole list, and a line owns nothing an ORM removal would have cleaned up. Rows loaded earlier
     * stay in the identity map, so the replace procedure resets $item->backlineRows after this.
     */
    public function deleteByItem(TechRiderItem $item): void
    {
        $this->getEntityManager()
            ->createQuery('DELETE FROM App\Entity\BandSpace\TechRiderBacklineRow r WHERE r.item = :item')
            ->setParameter('item', $item)
            ->execute();
    }
}
