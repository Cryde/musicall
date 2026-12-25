<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Service\File\StoredFileRemover;
use Symfony\Contracts\Service\Attribute\Required;

/** The real one, which tells ForgottenFileGuard what it was asked. */
readonly class GuardedStoredFileRemover extends StoredFileRemover
{
    private ForgottenFileGuard $guard;

    #[Required]
    public function setGuard(ForgottenFileGuard $guard): void
    {
        $this->guard = $guard;
    }

    public function pathsOf(object ...$rows): array
    {
        $paths = parent::pathsOf(...$rows);
        $this->guard->located($rows, $paths);

        return $paths;
    }

    public function removeFilesOf(object $row): void
    {
        $this->guard->deleted($this->pathsOf($row));
        parent::removeFilesOf($row);
    }

    public function removeOrLog(array $paths): void
    {
        $this->guard->deleted($paths);
        parent::removeOrLog($paths);
    }
}
