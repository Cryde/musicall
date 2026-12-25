<?php

declare(strict_types=1);

namespace App\Service\User;

use App\Entity\RefreshToken;
use App\Entity\User;
use App\Repository\RefreshTokenRepository;
use App\Repository\User\DeviceTokenRepository;

/**
 * Ends the sessions of an account (#1578): its refresh tokens, the push tokens of its phones and the reset link it
 * may still have waiting. Called in the caller's transaction, whose flush saves what changes on the account.
 *
 * An access token already handed out keeps working until it expires, an hour at most: accepted. It signs no phone up
 * for pushes any more, see DeviceTokenRegisterProcessor.
 */
readonly class AccountSessions
{
    public function __construct(
        private RefreshTokenRepository $refreshTokenRepository,
        private DeviceTokenRepository $deviceTokenRepository,
    ) {
    }

    public function endAll(User $account): void
    {
        $this->refreshTokenRepository->deleteForUsername($account->username);
        $this->endPushAndResetLink($account);
    }

    /** Keeps the session this refresh token belongs to. With none, or with somebody else's, every session ends. */
    public function endAllBut(User $account, ?string $refreshToken): void
    {
        $kept = $refreshToken === null ? null : $this->refreshTokenRepository->findOneBy(['refreshToken' => $refreshToken, 'username' => $account->username]);
        if (!$kept instanceof RefreshToken) {
            $this->endAll($account);

            return;
        }

        $this->refreshTokenRepository->deleteOtherSessions($kept);
        $this->endPushAndResetLink($account);
    }

    /** Every phone stops receiving pushes, the caller's included: nothing ties a push token to a session. */
    private function endPushAndResetLink(User $account): void
    {
        $this->deviceTokenRepository->deleteForUser($account);
        $account->token = null;
        $account->resetRequestDatetime = null;
        $account->sessionsEndedDatetime = new \DateTimeImmutable();
    }
}
