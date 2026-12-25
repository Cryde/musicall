<?php declare(strict_types=1);

namespace App\Repository\BandSpace;

use App\Entity\BandSpace\BandSpace;
use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\BandSpace\BandSpaceFolder;
use App\Repository\BandSpace\Filter\BandSpaceFileFilter;
use App\Entity\BandSpace\BandSpaceFileAttachment;
use App\Service\BandSpace\File\BandSpaceFileSourceTypes;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BandSpaceFile>
 */
class BandSpaceFileRepository extends ServiceEntityRepository
{
    /**
     * Guitar Pro 3 to 8, recognised by name: GP3 to GPX are stored as application/octet-stream and a .gp
     * as application/zip (#1428). Mirrors GUITAR_PRO_EXTENSIONS in assets/js/utils/guitarPro.js.
     */
    private const array GUITAR_PRO_EXTENSIONS = ['gp', 'gp3', 'gp4', 'gp5', 'gpx'];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BandSpaceFile::class);
    }

    /**
     * One page of files, tags and uploader included.
     *
     * @return BandSpaceFile[]
     */
    public function findByBandSpace(BandSpace $bandSpace, BandSpaceFileFilter $filter): array
    {
        $qb = $this->buildBandSpaceQuery($bandSpace, $filter)
            ->addSelect('u', 'f', 'cv', 't')
            ->leftJoin('bsf.createdBy', 'u')
            ->leftJoin('bsf.folder', 'f')
            ->leftJoin('bsf.tags', 't');

        $this->applySort($qb, $filter);

        $qb->setMaxResults($filter->limit)
            ->setFirstResult($filter->offset);

        // Paginator, not getResult(): the tags fetch join turns one file into one row per tag, so a
        // plain LIMIT cuts the window mid file and returns fewer files than asked for. The count
        // beside this one counts distinct files, so the shortfall reads as a page the caller has
        // already seen and the files behind it are never requested again.
        /** @var BandSpaceFile[] $files */
        $files = iterator_to_array(new Paginator($qb->getQuery()), false);

        return $files;
    }

    public function countByBandSpace(BandSpace $bandSpace, BandSpaceFileFilter $filter): int
    {
        $qb = $this->buildBandSpaceQuery($bandSpace, $filter)
            ->select('COUNT(DISTINCT bsf.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Files archived before the cutoff, for app:band-space:purge. Deliberately not scoped to a band
     * space: the command sweeps the whole table. Unbounded on purpose - the daily run only ever sees
     * one day's worth of newly-due files; add a limit here if that stops being true.
     *
     * @return BandSpaceFile[]
     */
    public function findArchivedOlderThan(\DateTimeImmutable $cutoff): array
    {
        return $this->createQueryBuilder('bsf')
            ->where('bsf.archiveDatetime IS NOT NULL')
            ->andWhere('bsf.archiveDatetime <= :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->orderBy('bsf.archiveDatetime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Live files sitting directly in any of the given folders, uploader and folder included.
     *
     * Entities rather than a bulk UPDATE on purpose: archiving a folder subtree has to write one
     * Archived activity per file and revoke the share links of each, so every row is needed anyway.
     * Only ever called on a subtree countActiveByFolderIds() has already found small enough.
     *
     * @param string[] $folderIds
     *
     * @return BandSpaceFile[]
     */
    public function findActiveByFolderIds(array $folderIds): array
    {
        if (count($folderIds) === 0) {
            return [];
        }

        return $this->createQueryBuilder('bsf')
            ->addSelect('u', 'f')
            ->leftJoin('bsf.createdBy', 'u')
            ->leftJoin('bsf.folder', 'f')
            ->where('bsf.folder IN (:folderIds)')
            ->andWhere('bsf.archiveDatetime IS NULL')
            ->setParameter('folderIds', $folderIds)
            ->orderBy('bsf.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Sends every file of $folder back to the root, without touching its subfolders.
     *
     * Bulk DQL, not an ORM loop: the rows are only ever loaded to have one nullable column blanked,
     * and the caller discards them immediately. Being a bulk update it fires no lifecycle event and
     * leaves any file already in the identity map pointing at the deleted folder, so read it back
     * through the repository rather than from an entity held across the call.
     */
    public function detachFromFolder(BandSpaceFolder $folder): void
    {
        $this->getEntityManager()
            ->createQuery('UPDATE App\Entity\BandSpace\BandSpaceFile bsf SET bsf.folder = NULL WHERE bsf.folder = :folder')
            ->setParameter('folder', $folder)
            ->execute();
    }

    /**
     * DQL rather than remove() and flush(): this runs after a failed chat send, when the transaction
     * that failed has closed the entity manager, and a closed manager refuses both. The versions go
     * first so their SET NULL on `current_version_id` lands on a row that still exists; attachments,
     * shares and tags follow by cascade. The stored objects are the caller's to delete.
     */
    public function deleteWithVersionsById(string $id): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager
            ->createQuery('DELETE FROM App\Entity\BandSpace\BandSpaceFileVersion v WHERE v.bandSpaceFile = :id')
            ->setParameter('id', $id)
            ->execute();
        $entityManager
            ->createQuery('DELETE FROM App\Entity\BandSpace\BandSpaceFile bsf WHERE bsf.id = :id')
            ->setParameter('id', $id)
            ->execute();
    }

    /**
     * DQL for the same reason: a failed chat send has closed the entity manager. An entity in hand keeps
     * its old archive date until it is refreshed.
     */
    public function archiveById(string $id, \DateTimeImmutable $archivedAt): void
    {
        $this->getEntityManager()
            ->createQuery('UPDATE App\Entity\BandSpace\BandSpaceFile bsf SET bsf.archiveDatetime = :archivedAt WHERE bsf.id = :id')
            ->setParameter('archivedAt', $archivedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $id)
            ->execute();
    }

    public function findOneByIdAndBandSpace(string $id, BandSpace $bandSpace): ?BandSpaceFile
    {
        return $this->createQueryBuilder('bsf')
            ->addSelect('u', 'f', 'cv', 't')
            ->leftJoin('bsf.createdBy', 'u')
            ->leftJoin('bsf.folder', 'f')
            ->leftJoin('bsf.currentVersion', 'cv')
            ->leftJoin('bsf.tags', 't')
            ->where('bsf.id = :id')
            ->andWhere('bsf.bandSpace = :bandSpace')
            ->setParameter('id', $id)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @param string[] $fileIds
     *
     * @return array<string, int> file id => version count
     */
    public function countVersionsByFileIds(array $fileIds): array
    {
        if (count($fileIds) === 0) {
            return [];
        }

        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('IDENTITY(v.bandSpaceFile) AS file_id', 'COUNT(v.id) AS version_count')
            ->from('App\Entity\BandSpace\BandSpaceFileVersion', 'v')
            ->where('v.bandSpaceFile IN (:fileIds)')
            ->groupBy('v.bandSpaceFile')
            ->setParameter('fileIds', $fileIds)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['file_id']] = (int) $row['version_count'];
        }

        return $counts;
    }

    /**
     * Live files sitting directly in each of the given folders, keyed by folder id.
     *
     * The one definition of a folder's own files, in the one shape that answers every caller: the
     * sidebar wants a number per folder, the folder endpoints want the number for one of them, and the
     * delete guard wants the total over a subtree, which is array_sum() over the same rows. It used to
     * be two methods with near identical names and different return shapes, so reaching for the wrong
     * one gave a plausible value nothing could flag, and the next change to what live means had to be
     * made twice or the two answers started disagreeing.
     *
     * Subfolders are not rolled up: a recursive count would need the tree walked per folder, and a
     * number that counts files the folder does not list is a number nobody can check. Folders holding
     * nothing are absent rather than zero, so a caller reads `$counts[$id] ?? 0`.
     *
     * One grouped query however many folders are asked for, which is what lets the delete guard refuse
     * a subtree too large to archive before findActiveByFolderIds() hydrates any of it.
     *
     * @param string[] $folderIds
     *
     * @return array<string, int> folder id => active file count
     */
    public function countActiveByFolderIds(array $folderIds): array
    {
        if (count($folderIds) === 0) {
            return [];
        }

        $rows = $this->createQueryBuilder('bsf')
            ->select('IDENTITY(bsf.folder) AS folder_id', 'COUNT(bsf.id) AS file_count')
            ->where('bsf.folder IN (:folderIds)')
            ->andWhere('bsf.archiveDatetime IS NULL')
            ->groupBy('bsf.folder')
            ->setParameter('folderIds', $folderIds)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['folder_id']] = (int) $row['file_count'];
        }

        return $counts;
    }

    /**
     * @param string[] $tagIds
     *
     * @return array<string, int> tag id => active file count
     */
    public function countByTagIds(array $tagIds): array
    {
        if (count($tagIds) === 0) {
            return [];
        }

        $rows = $this->createQueryBuilder('bsf')
            ->select('t.id AS tag_id', 'COUNT(DISTINCT bsf.id) AS file_count')
            ->innerJoin('bsf.tags', 't')
            ->where('t.id IN (:tagIds)')
            ->andWhere('bsf.archiveDatetime IS NULL')
            ->groupBy('t.id')
            ->setParameter('tagIds', $tagIds)
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string) $row['tag_id']] = (int) $row['file_count'];
        }

        return $counts;
    }

    /**
     * A file nobody attached to anything: no row in band_space_file_attachment.
     *
     * Shared by the `source=manual` filter and by the root of the folder tree, so the two cannot drift
     * apart. Takes an alias because the two callers can appear in the same query.
     */
    private static function standaloneExpression(string $alias): string
    {
        return sprintf(
            'NOT EXISTS (SELECT 1 FROM App\\Entity\\BandSpace\\BandSpaceFileAttachment %s '
            . 'WHERE %s.bandSpaceFile = bsf)',
            $alias,
            $alias,
        );
    }

    private function buildBandSpaceQuery(BandSpace $bandSpace, BandSpaceFileFilter $filter): QueryBuilder
    {
        $qb = $this->createQueryBuilder('bsf')
            ->leftJoin('bsf.currentVersion', 'cv')
            ->where('bsf.bandSpace = :bandSpace')
            // Archived and active are two disjoint views, never merged: the trash lists what the normal
            // collection hides, so no caller can accidentally mix a deleted file into a live listing.
            ->andWhere($filter->archivedOnly ? 'bsf.archiveDatetime IS NOT NULL' : 'bsf.archiveDatetime IS NULL')
            ->setParameter('bandSpace', $bandSpace);

        if ($filter->archivedOnly) {
            // BandSpaceFile::isAwaitingPurge()
            $qb->andWhere('bsf.archiveDatetime >= bsf.creationDatetime');
        }

        if ($filter->folderId !== null) {
            $qb->andWhere('bsf.folder = :folderId')
                ->setParameter('folderId', $filter->folderId);
        } elseif ($filter->rootOnly) {
            // The root of the tree, not the whole space: see BandSpaceFileFilter::$rootOnly for why an
            // attachment with no folder belongs to its virtual folder rather than here.
            $qb->andWhere('bsf.folder IS NULL')
                ->andWhere(self::standaloneExpression('attRoot'));
        }

        if ($filter->tagId !== null) {
            $qb->andWhere(':tagId MEMBER OF bsf.tags')
                ->setParameter('tagId', $filter->tagId);
        }

        if ($filter->source !== null) {
            if ($filter->source === 'manual') {
                $qb->andWhere(self::standaloneExpression('attMan'));
            } else {
                $bySongFolder = $filter->sourceId !== null && $filter->songFolderId !== null;
                $qb->andWhere(
                    'EXISTS (SELECT 1 FROM App\\Entity\\BandSpace\\BandSpaceFileAttachment attSrc '
                    . 'WHERE attSrc.bandSpaceFile = bsf AND attSrc.sourceType = :source'
                    . ($filter->sourceId !== null ? ' AND attSrc.sourceId = :sourceId' : '')
                    . ($bySongFolder ? ' AND attSrc.songFolder = :songFolderId' : '')
                    . ')'
                )->setParameter('source', $filter->source);

                if ($filter->sourceId !== null) {
                    $qb->setParameter('sourceId', $filter->sourceId);
                }
                if ($bySongFolder) {
                    $qb->setParameter('songFolderId', $filter->songFolderId);
                }
            }
        } elseif ($filter->sourceId !== null) {
            // sourceId without source: scope by id only.
            $qb->andWhere(
                'EXISTS (SELECT 1 FROM App\\Entity\\BandSpace\\BandSpaceFileAttachment attId '
                . 'WHERE attId.bandSpaceFile = bsf AND attId.sourceId = :sourceId)'
            )->setParameter('sourceId', $filter->sourceId);
        }

        $trimmedQuery = $filter->query !== null ? trim($filter->query) : '';
        if ($trimmedQuery !== '') {
            $qb->andWhere('LOWER(bsf.originalName) LIKE :query')
                ->setParameter('query', '%' . mb_strtolower($trimmedQuery) . '%');
        }

        if ($filter->mime !== null && $filter->mime !== '') {
            $qb->andWhere('cv.mimeType LIKE :mime')
                ->setParameter('mime', $filter->mime . '%');
        }

        if ($filter->uploaderId !== null) {
            $qb->andWhere('bsf.createdBy = :uploaderId')
                ->setParameter('uploaderId', $filter->uploaderId);
        }

        if ($filter->guitarProOnly) {
            $this->restrictToGuitarProNames($qb);
        }

        return $qb;
    }

    private function restrictToGuitarProNames(QueryBuilder $qb): void
    {
        $nameEndsWith = [];
        foreach (self::GUITAR_PRO_EXTENSIONS as $index => $extension) {
            $nameEndsWith[] = 'LOWER(bsf.originalName) LIKE :guitarProName' . $index;
            $qb->setParameter('guitarProName' . $index, '%.' . $extension);
        }

        $qb->andWhere($qb->expr()->orX(...$nameEndsWith));
    }

    private function applySort(QueryBuilder $qb, BandSpaceFileFilter $filter): void
    {
        $direction = strtolower($filter->order) === 'asc' ? 'ASC' : 'DESC';

        match ($filter->sort) {
            'name' => $qb->orderBy('bsf.originalName', $direction),
            'size' => $qb->orderBy('cv.size', $direction),
            // A new version, a rename or a move dates the file, so the tab a member just reworked rises
            // to the top. A file never touched since its upload has no update date yet.
            'updated' => $qb->addSelect('COALESCE(bsf.updateDatetime, bsf.creationDatetime) AS HIDDEN lastChangeDatetime')
                ->orderBy('lastChangeDatetime', $direction),
            default => $qb->orderBy('bsf.creationDatetime', $direction),
        };

        // Ties are the rule rather than the exception here: a batch upload stamps one creation
        // datetime on every file in it, and two files can share a size or a name. Without a total
        // order the database may put a tied row on two consecutive pages and on neither of them, so
        // paging would quietly drop files. The id settles every tie.
        $qb->addOrderBy('bsf.id', $direction);
    }

    /**
     * Command palette search. The folder comes along because it is the hit's subtitle.
     *
     * @return BandSpaceFile[]
     */
    public function searchByBandSpace(BandSpace $bandSpace, string $search, int $limit): array
    {
        return $this->createQueryBuilder('bsf')
            ->addSelect('f')
            ->leftJoin('bsf.folder', 'f')
            ->where('bsf.bandSpace = :bandSpace')
            ->andWhere('bsf.archiveDatetime IS NULL')
            ->andWhere('LOWER(bsf.originalName) LIKE :search')
            ->setParameter('bandSpace', $bandSpace)
            ->setParameter('search', '%' . $search . '%')
            ->orderBy('bsf.originalName', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Command palette recents (#1046): the most recently created or edited, newest first. DQL takes no
     * expression in ORDER BY, hence the hidden select.
     *
     * Chat images and voice notes are left out (#973, #974): every message carrying one adds a file,
     * so after any conversation they would fill every slot, and they are reached from the chat and the
     * « Chat » folder anyway. They stay findable by name through search.
     *
     * @return BandSpaceFile[]
     */
    public function findRecentByBandSpace(BandSpace $bandSpace, int $limit): array
    {
        return $this->createPaletteQueryBuilder($bandSpace)
            ->addSelect('COALESCE(bsf.updateDatetime, bsf.creationDatetime) AS HIDDEN recency')
            ->orderBy('recency', 'DESC')
            ->addOrderBy('bsf.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * The items of a member's « Ouverts par moi » history the palette may still list (#1047), in no
     * particular order: the history gives it.
     *
     * @param string[] $ids
     *
     * @return BandSpaceFile[]
     */
    public function findOpenedByIds(BandSpace $bandSpace, array $ids): array
    {
        return $this->createPaletteQueryBuilder($bandSpace)
            ->andWhere('bsf.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    /** What the palette may list with nothing typed, recents and opened items alike: the rule lives here once. */
    private function createPaletteQueryBuilder(BandSpace $bandSpace): QueryBuilder
    {
        return $this->createQueryBuilder('bsf')
            ->addSelect('f')
            ->leftJoin('bsf.folder', 'f')
            ->where('bsf.bandSpace = :bandSpace')
            ->andWhere('bsf.archiveDatetime IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM ' . BandSpaceFileAttachment::class . ' chatMedia WHERE chatMedia.bandSpaceFile = bsf AND chatMedia.sourceType = :chatMessage)')
            ->setParameter('chatMessage', BandSpaceFileSourceTypes::CHAT_MESSAGE)
            ->setParameter('bandSpace', $bandSpace);
    }

    /**
     * Which of the given files still exist in this band space and are not in the trash, as ids only:
     * the chat asks it for a whole page of images and needs nothing but the answer (#973).
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public function findLiveIdsAmong(array $ids, string $bandSpaceId): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->liveFilesAmong($ids, $bandSpaceId)
            ->select('bsf.id AS id')
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['id'], $rows));
    }

    /**
     * The current version of each of these files that is not in the bin, for the chat's file cards
     * (#1549): the download endpoints answer 404 for a file in the bin. One query whatever their number.
     *
     * @param list<string> $ids
     *
     * @return array<string, array{mime_type: string, size: int|null, version_number: int}> lower-cased file id => its current version
     */
    public function findLiveCurrentVersions(array $ids, string $bandSpaceId): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = $this->liveFilesAmong($ids, $bandSpaceId)
            ->select('bsf.id AS id', 'version.mimeType AS mimeType', 'version.size AS size', 'version.versionNumber AS versionNumber')
            ->join('bsf.currentVersion', 'version')
            ->getQuery()
            ->getArrayResult();

        $versions = [];
        foreach ($rows as $row) {
            $versions[mb_strtolower((string) $row['id'])] = [
                'mime_type' => (string) $row['mimeType'],
                'size' => $row['size'] !== null ? (int) $row['size'] : null,
                'version_number' => (int) $row['versionNumber'],
            ];
        }

        return $versions;
    }

    /**
     * The files of this space among these ids that are not in the bin, the one definition of a live file
     * the lookups by id share.
     *
     * @param string[] $ids
     */
    private function liveFilesAmong(array $ids, string $bandSpaceId): QueryBuilder
    {
        return $this->createQueryBuilder('bsf')
            ->where('bsf.id IN (:ids)')
            ->andWhere('IDENTITY(bsf.bandSpace) = :bandSpaceId')
            ->andWhere('bsf.archiveDatetime IS NULL')
            ->setParameter('ids', $ids)
            ->setParameter('bandSpaceId', $bandSpaceId);
    }

    /**
     * The files of a bulk selection, scoped to the band space so an id from another space comes back
     * as missing rather than acted on.
     *
     * Archived rows are deliberately not filtered, like findOneByIdAndBandSpace: bulk delete wants
     * live files and bulk restore wants trashed ones, so each caller applies its own predicate.
     *
     * Results are re-sorted into the requested order, because the refusals name the files that
     * blocked the batch and that list has to read in the order the member ticked them.
     *
     * @param string[] $ids
     * @return BandSpaceFile[]
     */
    public function findByIdsAndBandSpace(array $ids, BandSpace $bandSpace): array
    {
        if (count($ids) === 0) {
            return [];
        }

        /** @var BandSpaceFile[] $files */
        $files = $this->createQueryBuilder('bsf')
            ->addSelect('u', 'f')
            ->leftJoin('bsf.createdBy', 'u')
            ->leftJoin('bsf.folder', 'f')
            ->where('bsf.id IN (:ids)')
            ->andWhere('bsf.bandSpace = :bandSpace')
            ->setParameter('ids', $ids)
            ->setParameter('bandSpace', $bandSpace)
            ->getQuery()
            ->getResult();

        $rank = array_flip(array_values($ids));
        usort($files, static fn (BandSpaceFile $a, BandSpaceFile $b): int
            => ($rank[(string) $a->id] ?? PHP_INT_MAX) <=> ($rank[(string) $b->id] ?? PHP_INT_MAX));

        return $files;
    }

    /**
     * Which of these files an activity line may still link to (#1354): one in the bin answers 404 to the Files screen.
     *
     * @param string[] $ids
     *
     * @return string[]
     */
    public function findIdsStillOpenable(BandSpace $bandSpace, array $ids): array
    {
        return $this->liveFilesAmong($ids, (string) $bandSpace->id)
            ->select('bsf.id')
            ->getQuery()
            ->getSingleColumnResult();
    }
}
