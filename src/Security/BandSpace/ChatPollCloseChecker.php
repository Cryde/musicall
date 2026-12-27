<?php

declare(strict_types=1);

namespace App\Security\BandSpace;

use App\Entity\BandSpace\BandSpaceMembership;
use App\Enum\BandSpace\Role;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Closing a poll of the chat (#1645) is for its creator or an admin, the rule deleting its message has. */
readonly class ChatPollCloseChecker
{
    public function canClose(string $creatorId, BandSpaceMembership $membership): bool
    {
        return $membership->role === Role::Admin || $creatorId === (string) $membership->user->id;
    }

    public function checkCanClose(string $creatorId, BandSpaceMembership $membership): void
    {
        if (!$this->canClose($creatorId, $membership)) {
            throw new AccessDeniedHttpException('band_space.chat.poll_close_forbidden');
        }
    }
}
