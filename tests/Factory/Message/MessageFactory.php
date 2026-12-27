<?php

declare(strict_types=1);

namespace App\Tests\Factory\Message;

use App\Entity\Message\Message;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

final class MessageFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'author' => UserFactory::new(),
            'content' => self::faker()->text(),
            'creationDatetime' => new \DateTimeImmutable(),
            'thread' => MessageThreadFactory::new(),
        ];
    }

    public static function class(): string
    {
        return Message::class;
    }
}
