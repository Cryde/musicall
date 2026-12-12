<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A patch list or backline save names the revision of the rows it was built on (#1493), instead of
 * the item's update date, which a rename or a PDF toggle also moved. Every existing list starts at 0.
 *
 * The default stays on the column: the release still serving during the deploy inserts without it.
 */
final class Version20261212112618 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1493: band_space_tech_rider_item takes a rows_revision';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band_space_tech_rider_item ADD rows_revision INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE band_space_tech_rider_item DROP rows_revision');
    }
}
