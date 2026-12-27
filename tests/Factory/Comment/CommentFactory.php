<?php

declare(strict_types=1);

namespace App\Tests\Factory\Comment;

use App\Entity\Comment\Comment;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

final class CommentFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'author' => UserFactory::new(),
            'content' => self::faker()->text(),
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
            'thread' => CommentThreadFactory::new(),
        ];
    }

    public static function class(): string
    {
        return Comment::class;
    }
}
