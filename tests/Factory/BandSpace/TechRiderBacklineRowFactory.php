<?php

declare(strict_types=1);

namespace App\Tests\Factory\BandSpace;

use App\Entity\BandSpace\TechRiderBacklineRow;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<TechRiderBacklineRow>
 */
final class TechRiderBacklineRowFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'item' => TechRiderItemFactory::new(),
            // Pinned rather than faked: position orders the rows the assertions read.
            'name' => 'Ampli basse',
            'position' => 0,
        ];
    }

    public static function class(): string
    {
        return TechRiderBacklineRow::class;
    }
}
