<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Gesdinet\JWTRefreshTokenBundle\Entity\RefreshToken as BaseRefreshToken;

/**
 * The indexes are on this class because the bundle maps both columns on a mapped superclass, which cannot
 * carry one. Every family lookup reads `family`: a token issued in place of another inherits the
 * family of the one it replaced, so a login and each refresh descending from it share one value.
 * Ending or renaming an account's sessions filters on `username`: with no index to read, that locks every
 * row, and everybody else's sign-in waits for it (#1578).
 */
#[ORM\Entity]
#[ORM\Table(name: 'refresh_tokens')]
#[ORM\Index(name: 'idx_refresh_tokens_family', fields: ['family'])]
#[ORM\Index(name: 'idx_refresh_tokens_username', fields: ['username'])]
class RefreshToken extends BaseRefreshToken
{
}
