<?php

declare(strict_types=1);

namespace App\Procedure\Publication;

use App\Entity\Comment\CommentThread;
use App\Entity\Image\PublicationCover;
use App\Entity\Publication;
use App\Repository\PublicationRepository;
use App\Service\File\StoredFileRemover;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Hard-deletes a publication and every piece of data attached to it:
 * - PublicationImage rows and the PublicationCover, then their files
 * - ViewCache + every View row (Doctrine cascade + DB FK ON DELETE CASCADE)
 * - VoteCache + every Vote row (Doctrine cascade + DB FK ON DELETE CASCADE)
 * - All Comments in the thread, each with its own VoteCache + Vote rows
 * - The CommentThread itself
 * - map_publication_tag M2M rows (DB FK ON DELETE CASCADE)
 *
 * Author, SubCategory, and the Tag entities themselves are preserved.
 */
readonly class PublicationDeleteProcedure
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PublicationRepository  $publicationRepository,
        private StoredFileRemover      $storedFileRemover,
    ) {
    }

    public function delete(Publication $publication): void
    {
        $publicationId = (int) $publication->id;

        // Reset the unit of work and re-fetch the publication. This avoids Doctrine raising
        // ORMInvalidArgumentException for View/Vote entities that may be lingering in the
        // identity map and pointing to caches we're about to cascade-remove. In production
        // it's a no-op; in tests it sidesteps Foundry-seeded metric rows.
        $this->entityManager->clear();
        $publication = $this->publicationRepository->find($publicationId);
        if (!$publication instanceof Publication) {
            return;
        }

        // Capture the thread before removing the publication: Publication.thread is M2O without
        // cascade=remove, so the CommentThread survives the publication's deletion and must be
        // cleaned up separately.
        $thread = $publication->thread;

        // Publication ↔ PublicationCover is a bi-directional OneToOne (publication.cover_id and
        // cover.publication_id both exist as FKs). Letting cascade=remove fire on the publication
        // would make Doctrine try to topologically sort two interdependent DELETEs and throw
        // CycleDetectedException. Break the cycle from the cover's end only: nulling publication.cover
        // would make its orphanRemoval delete the cover before the publication itself is gone.
        // Looked up from that end as well: two overlapping uploads could leave a cover its publication does not point at.
        $cover = $this->entityManager->getRepository(PublicationCover::class)->findOneBy(['publication' => $publication]);
        $files = $this->storedFileRemover->pathsOf(...array_filter([$cover, $publication->cover]), ...$publication->images);
        if ($cover instanceof PublicationCover) {
            $cover->publication = null;
            $this->entityManager->flush();
            $this->entityManager->remove($cover);
        }

        // PublicationImage is OneToMany without cascade=remove on the publication side.
        foreach ($publication->images->toArray() as $image) {
            $this->entityManager->remove($image);
        }

        $this->entityManager->remove($publication);
        $this->entityManager->flush();
        $this->storedFileRemover->removeOrLog($files);

        if (!$thread instanceof CommentThread) {
            return;
        }

        // The thread is orphan now. Comments must go via the EM (not bulk DQL) so each
        // comment's voteCache cascades and its Vote rows die at the DB level.
        foreach ($thread->comments->toArray() as $comment) {
            $this->entityManager->remove($comment);
        }
        $this->entityManager->remove($thread);
        $this->entityManager->flush();
    }
}
