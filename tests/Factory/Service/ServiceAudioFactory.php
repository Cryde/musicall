<?php

declare(strict_types=1);

namespace App\Tests\Factory\Service;

use App\Entity\Service\ServiceAudio;
use App\Enum\Service\BeforeAfterSide;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * A stored sound's row, without its file: write one to the filesystem when the test needs it.
 *
 * @extends PersistentObjectFactory<ServiceAudio>
 */
final class ServiceAudioFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'service' => ServiceFactory::new()->soundEngineering(),
            'side' => BeforeAfterSide::After,
            'durationSeconds' => 2,
            'peaks' => [0, 255],
            'size' => 10,
            'storagePath' => 'after.m4a',
        ];
    }

    public static function class(): string
    {
        return ServiceAudio::class;
    }
}
