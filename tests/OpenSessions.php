<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\RefreshToken;
use App\Entity\User\DeviceToken;
use App\Tests\Factory\User\DeviceTokenFactory;
use App\Tests\Factory\User\RefreshTokenFactory;

/**
 * Every refresh token and push token left in the database, so the ways to end the sessions of an account are all held
 * to the same assertion (#1578).
 */
final class OpenSessions
{
    /** @return array{refresh_tokens: list<string>, push_tokens: list<string>} each list sorted */
    public static function all(): array
    {
        $refreshTokens = array_map(static fn (RefreshToken $token): string => (string) $token->getRefreshToken(), RefreshTokenFactory::all());
        $pushTokens = array_map(static fn (DeviceToken $device): string => $device->token, DeviceTokenFactory::all());
        sort($refreshTokens);
        sort($pushTokens);

        return ['refresh_tokens' => $refreshTokens, 'push_tokens' => $pushTokens];
    }
}
