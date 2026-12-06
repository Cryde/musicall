<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A patch row can point at the stage plot element it came from, and carries a stand, 48V and a
 * monitor type (#1466). Existing rows point at nothing and need no phantom power.
 */
final class Version20261206100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1466: link tech rider patch rows to the stage plot, add stand, 48V and monitor type';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band_space_tech_rider_patch_row ADD element_id VARCHAR(64) DEFAULT NULL, ADD suggestion VARCHAR(40) DEFAULT NULL, ADD stand VARCHAR(60) DEFAULT NULL, ADD phantom_power TINYINT(1) DEFAULT 0 NOT NULL, ADD monitor_type VARCHAR(60) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band_space_tech_rider_patch_row DROP element_id, DROP suggestion, DROP stand, DROP phantom_power, DROP monitor_type');
    }
}
