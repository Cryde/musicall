<?php

declare(strict_types=1);

namespace App\Tests\Factory\BandSpace;

use App\Entity\BandSpace\BandSpaceMembership;
use App\Enum\BandSpace\Role;
use App\Tests\Factory\User\UserFactory;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<BandSpaceMembership>
 */
final class BandSpaceMembershipFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'bandSpace' => BandSpaceFactory::new(),
            'user' => UserFactory::new(),
            'role' => Role::User,
            'creationDatetime' => \DateTimeImmutable::createFromMutable(self::faker()->dateTime()),
        ];
    }

    public static function class(): string
    {
        return BandSpaceMembership::class;
    }
}
