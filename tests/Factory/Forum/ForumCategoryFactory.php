<?php

declare(strict_types=1);

namespace App\Tests\Factory\Forum;

use App\Entity\Forum\ForumCategory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

final class ForumCategoryFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'creationDatetime' => new \DateTimeImmutable(),
            'forumSource' => ForumSourceFactory::new()->asRoot(),
            'locale' => 'fr',
            'position' => self::faker()->randomNumber(),
            'title' => self::faker()->text(255),
        ];
    }

    public static function class(): string
    {
        return ForumCategory::class;
    }
}
