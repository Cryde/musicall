<?php

declare(strict_types=1);

namespace App\Service\File;

use Doctrine\ORM\EntityManagerInterface;
use Vich\UploaderBundle\Handler\UploadHandlerInterface;

/**
 * Replaces a stored file and its row. The new file is stored, then saved, and only then does the old one go: whatever
 * fails, the row in place names a file that is there.
 */
readonly class StoredFileReplacer
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UploadHandlerInterface $uploadHandler,
        private StoredFileRemover $storedFileRemover,
    ) {
    }

    /**
     * The old row is read by its unique key, since its owner may not point at it: two overlapping uploads used to
     * leave such a row. The oldest ones never got that key, and are only known by the owner that points at them.
     *
     * @template T of object
     *
     * @param array<string, object>  $uniqueKey   what only one row may hold, for example its member
     * @param T|null                 $attachedRow the one the owner points at
     * @param T                      $newRow      not saved yet, holding the uploaded file
     * @param callable(T|null): void $attach      gives the owner its row: null while the old one goes, then the new one
     */
    public function replace(array $uniqueKey, ?object $attachedRow, object $newRow, string $fileProperty, callable $attach): void
    {
        $oldRow = $this->entityManager->getRepository($newRow::class)->findOneBy($uniqueKey) ?? $attachedRow;
        $oldFiles = $oldRow === null ? [] : $this->storedFileRemover->pathsOf($oldRow);
        $this->uploadHandler->upload($newRow, $fileProperty);

        try {
            $this->entityManager->wrapInTransaction(function () use ($oldRow, $newRow, $attach): void {
                if ($oldRow !== null) {
                    $attach(null);
                    $this->entityManager->remove($oldRow);
                    // Flushed first: the new row would otherwise meet the old one on their unique key.
                    $this->entityManager->flush();
                }

                $attach($newRow);
                $this->entityManager->persist($newRow);
            });
        } catch (\Throwable $exception) {
            $this->storedFileRemover->removeOrLog($this->storedFileRemover->pathsOf($newRow));
            throw $exception;
        }

        $this->storedFileRemover->removeOrLog($oldFiles);
    }
}
