<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The lines of a backline section (#1467): what each piece of gear is, how many, who brings it, and
 * the stage plot element it came from.
 */
final class Version20261206140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1467: tech rider backline rows';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE band_space_tech_rider_backline_row (id CHAR(36) NOT NULL, name VARCHAR(120) NOT NULL, quantity SMALLINT NOT NULL, provided_by VARCHAR(10) DEFAULT \'venue\' NOT NULL, note VARCHAR(180) DEFAULT NULL, element_id VARCHAR(64) DEFAULT NULL, suggestion VARCHAR(40) DEFAULT NULL, position INT NOT NULL, tech_rider_item_id CHAR(36) NOT NULL, INDEX idx_backline_row_item_pos (tech_rider_item_id, position), INDEX IDX_F0D66033ABF1CA3A (tech_rider_item_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE band_space_tech_rider_backline_row ADD CONSTRAINT FK_F0D66033ABF1CA3A FOREIGN KEY (tech_rider_item_id) REFERENCES band_space_tech_rider_item (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band_space_tech_rider_backline_row DROP FOREIGN KEY FK_F0D66033ABF1CA3A');
        $this->addSql('DROP TABLE band_space_tech_rider_backline_row');
    }
}
