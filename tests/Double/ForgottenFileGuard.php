<?php

declare(strict_types=1);

namespace App\Tests\Double;

use Doctrine\ORM\Event\PreRemoveEventArgs;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Vich\UploaderBundle\Mapping\Attribute\Uploadable;

/**
 * Fails a request that removed a row without having its file deleted (#1576). It looks at the rows, so a test does not
 * have to store a file, nor name one.
 */
class ForgottenFileGuard
{
    /** @var array<int, object> by object id, as below */
    private array $removedRows = [];
    /** @var array<int, object> */
    private array $locatedRows = [];
    /** @var list<string> */
    private array $locatedPaths = [];
    /** @var list<string> */
    private array $deletedPaths = [];

    public function preRemove(PreRemoveEventArgs $event): void
    {
        $row = $event->getObject();
        if ((new \ReflectionClass($row))->getAttributes(Uploadable::class) !== []) {
            $this->removedRows[spl_object_id($row)] = $row;
        }
    }

    /**
     * @param array<object> $rows
     * @param list<string>  $paths
     */
    public function located(array $rows, array $paths): void
    {
        foreach ($rows as $row) {
            $this->locatedRows[spl_object_id($row)] = $row;
        }
        $this->locatedPaths = [...$this->locatedPaths, ...$paths];
    }

    /** @param list<string> $paths */
    public function deleted(array $paths): void
    {
        $this->deletedPaths = [...$this->deletedPaths, ...$paths];
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        $forgotten = [
            ...array_map(static fn (object $row): string => $row::class, array_diff_key($this->removedRows, $this->locatedRows)),
            ...array_diff($this->locatedPaths, $this->deletedPaths),
        ];
        $this->removedRows = $this->locatedRows = $this->locatedPaths = $this->deletedPaths = [];

        // A deletion that was refused or has failed keeps its files.
        if ($forgotten !== [] && $event->getResponse()->isSuccessful()) {
            throw new \LogicException('Removed without its file, which StoredFileRemover has to delete: ' . implode(', ', $forgotten));
        }
    }
}
