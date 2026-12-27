<?php declare(strict_types=1);

namespace App\Repository\User;

/** The DQL twin of User::isPubliclyVisible(), for queries that list other users' content. */
readonly class UserVisibilityCondition
{
    /** DQL condition: the account behind `$userAlias` is neither closed nor suspended. */
    public function publiclyVisible(string $userAlias): string
    {
        return sprintf('%1$s.deletionDatetime IS NULL AND %1$s.suspensionDatetime IS NULL', $userAlias);
    }
}
