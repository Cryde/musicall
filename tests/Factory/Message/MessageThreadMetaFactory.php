<?php

declare(strict_types=1);

namespace App\Tests\Factory\Message;

use App\Entity\Message\MessageThreadMeta;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

final class MessageThreadMetaFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'creationDatetime' => new \DateTimeImmutable(),
            'isDeleted' => false,
            'lastReadDatetime' => null,
            'thread' => MessageThreadFactory::new(),
            'user' => UserFactory::new(),
        ];
    }

    public static function class(): string
    {
        return MessageThreadMeta::class;
    }
}
