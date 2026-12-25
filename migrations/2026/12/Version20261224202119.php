<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** The activity of a public download names the link that was opened, no longer the visitor's address (#1577). */
final class Version20261224202119 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1577: remove the ip key from band_space_activity payloads';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE band_space_activity SET payload = JSON_REMOVE(payload, '$.ip') WHERE JSON_EXISTS(payload, '$.ip')");
    }

    /** The addresses cannot be brought back, so there is nothing to undo. */
    public function down(Schema $schema): void
    {
    }
}
