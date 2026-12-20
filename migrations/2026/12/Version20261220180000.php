<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * An agenda card in the chat can name one date of a recurring entry (#1547). Null for every existing
 * row, which keeps rendering as it did.
 */
final class Version20261220180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1547: message_attachment names the agenda occurrence it points at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message_attachment ADD agenda_occurrence_date DATE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message_attachment DROP agenda_occurrence_date');
    }
}
