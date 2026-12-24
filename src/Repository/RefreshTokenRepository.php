<?php declare(strict_types=1);

namespace App\Repository;

use App\Entity\RefreshToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Not the entity's repositoryClass, which stays the bundle's own: this only adds the revocation the
 * application needs.
 *
 * @extends ServiceEntityRepository<RefreshToken>
 */
class RefreshTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RefreshToken::class);
    }

    /**
     * Moves every session of an account to its new username, so the devices it is signed in on keep
     * refreshing after a rename (#1025). The bundle stores the username, not a key to the user, and
     * resolves it at each refresh. DQL for the same reason as the delete below.
     *
     * Tokens already carrying the new name belong to a previous owner of it, so they go first (#1578). The
     * account's own are left out: the column ignores case, and « bob » renamed to « Bob » would lose them.
     */
    public function renameUsername(string $oldUsername, string $newUsername): void
    {
        $this->getEntityManager()
            ->createQuery('DELETE FROM App\Entity\RefreshToken t WHERE t.username = :newUsername AND t.username <> :oldUsername')
            ->setParameter('oldUsername', $oldUsername)
            ->setParameter('newUsername', $newUsername)
            ->execute();

        $this->getEntityManager()
            ->createQuery('UPDATE App\Entity\RefreshToken t SET t.username = :newUsername WHERE t.username = :oldUsername')
            ->setParameter('oldUsername', $oldUsername)
            ->setParameter('newUsername', $newUsername)
            ->execute();
    }

    /**
     * Ends every session of an account. DQL rather than find and remove: the rows are only loaded
     * to be thrown away, and a refresh token has no lifecycle listener. Keyed by username, which is
     * how the bundle stores them.
     */
    public function deleteForUsername(string $username): void
    {
        $this->getEntityManager()
            ->createQuery('DELETE FROM App\Entity\RefreshToken t WHERE t.username = :username')
            ->setParameter('username', $username)
            ->execute();
    }

    /**
     * Ends every session of the token's account but its own, meaning the token and those sharing its family.
     * The null tests are for a Google or Apple sign-in on the web, which saves its token with no family until the
     * first refresh, and SQL never finds null different: such a token keeps only itself, or goes with the others.
     */
    public function deleteOtherSessions(RefreshToken $current): void
    {
        $this->getEntityManager()
            ->createQuery(<<<'DQL'
                DELETE FROM App\Entity\RefreshToken t
                WHERE t.username = :username
                AND t.id <> :id
                AND (t.family IS NULL OR :family IS NULL OR t.family <> :family)
                DQL)
            ->setParameter('username', $current->getUsername())
            ->setParameter('id', $current->getId())
            ->setParameter('family', $current->getFamily())
            ->execute();
    }
}
