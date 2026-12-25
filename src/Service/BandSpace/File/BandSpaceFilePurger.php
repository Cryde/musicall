<?php declare(strict_types=1);

namespace App\Service\BandSpace\File;

use App\Entity\BandSpace\BandSpaceFile;
use App\Entity\BandSpace\BandSpaceFileVersion;
use App\Repository\BandSpace\BandSpaceFileVersionRepository;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemException;

/**
 * Destroys a file for good: every version's stored object, every version row, then the file row.
 *
 * Shared by app:band-space:purge, which sweeps files past their grace period, and by the trash's
 * "delete permanently" endpoint, which does the same thing on demand. One implementation because
 * getting this wrong silently orphans objects in the bucket, and an orphan is invisible: nothing in
 * the application ever points at it again.
 */
readonly class BandSpaceFilePurger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BandSpaceFileVersionRepository $bandSpaceFileVersionRepository,
        private StoredFileRemover $storedFileRemover,
    ) {
    }

    /**
     * @return bool false when the file is no longer in the trash and was therefore left alone
     *
     * @throws FilesystemException when the storage refuses: the file stays in the trash, for the next run to purge
     */
    public function purge(BandSpaceFile $file): bool
    {
        // Re-read before destroying anything. app:band-space:purge loads its whole batch up front and
        // then purges one file at a time, so by the time it reaches this file a member may have restored
        // it: the entity in hand would still carry the archiveDatetime it had when the batch was read.
        // Refusing here is the only thing standing between a last-minute restore and silent, permanent
        // loss of the file the member just asked to keep.
        $this->entityManager->refresh($file);
        if (!$file->archiveDatetime instanceof \DateTimeImmutable) {
            return false;
        }

        // One version at a time, object first then row, so a storage that refuses leaves no row without its object.
        // The current version goes last: until then the file still has a content to be restored with.
        foreach ($this->versionsCurrentLast($file) as $index => $version) {
            if ($index > 0) {
                // The object of the version before is gone: its row goes before the next object does.
                $this->entityManager->flush();
            }
            $this->storedFileRemover->removeFilesOf($version);
            $this->entityManager->remove($version);
        }

        // With the current version, which it points at.
        $this->entityManager->remove($file);
        $this->entityManager->flush();

        return true;
    }

    /** @return BandSpaceFileVersion[] */
    private function versionsCurrentLast(BandSpaceFile $file): array
    {
        $versions = $this->bandSpaceFileVersionRepository->findByFileNewestFirst($file);
        usort($versions, static fn (BandSpaceFileVersion $a, BandSpaceFileVersion $b): int => ($a === $file->currentVersion) <=> ($b === $file->currentVersion));

        return $versions;
    }
}
