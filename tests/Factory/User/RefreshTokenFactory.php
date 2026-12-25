<?php

declare(strict_types=1);

namespace App\Tests\Factory\User;

use App\Entity\RefreshToken;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * No family unless a test gives one, as after a Google or Apple sign-in on the web: the bundle's setter refuses null.
 *
 * @extends PersistentObjectFactory<RefreshToken>
 */
final class RefreshTokenFactory extends PersistentObjectFactory
{
    protected function defaults(): array
    {
        return [
            'refreshToken' => bin2hex(random_bytes(64)),
            'username' => self::faker()->userName(),
            'valid' => new \DateTimeImmutable('+1 month'),
        ];
    }

    public static function class(): string
    {
        return RefreshToken::class;
    }
}
