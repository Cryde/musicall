<?php declare(strict_types=1);

namespace App\Tests\Factory\BandSpace\File;

use App\Entity\BandSpace\BandSpaceFile;
use App\Tests\Factory\BandSpace\BandSpaceFactory;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<BandSpaceFile>
 */
final class BandSpaceFileFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'bandSpace' => BandSpaceFactory::new(),
            'createdBy' => UserFactory::new(),
            'originalName' => self::faker()->word() . '.pdf',
            // Before any archive date a test sets: the other way round means BandSpaceFile::isAwaitingPurge().
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-10 years', '2025-12-31')),
        ];
    }

    /**
     * @param array{type: string, id: string, attachedBy?: \App\Entity\User} $source
     */
    public function withAttachment(array $source): self
    {
        return $this->afterPersist(function (\App\Entity\BandSpace\BandSpaceFile $file) use ($source): void {
            BandSpaceFileAttachmentFactory::createOne([
                'bandSpaceFile' => $file,
                'sourceType' => $source['type'],
                'sourceId' => $source['id'],
                'attachedBy' => $source['attachedBy'] ?? $file->createdBy,
            ]);
        });
    }

    public static function class(): string
    {
        return BandSpaceFile::class;
    }
}
