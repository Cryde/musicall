<?php

declare(strict_types=1);

namespace App\Tests\Factory\Forum;

use App\Entity\Forum\ForumPost;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

final class ForumPostFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'content' => self::faker()->text(),
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'creator' => UserFactory::new(),
            'topic' => ForumTopicFactory::new(),
            'updateDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
        ];
    }

    public static function class(): string
    {
        return ForumPost::class;
    }
}
