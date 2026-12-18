<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A tech rider is written in one language (#1498). Every existing rider was printed in French, so it
 * stays French.
 *
 * The default stays on the column: the release still serving during the deploy inserts without it.
 */
final class Version20261218214646 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1498: band_space_tech_rider takes a language';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE band_space_tech_rider ADD language VARCHAR(2) DEFAULT 'fr' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band_space_tech_rider DROP language');
    }
}
