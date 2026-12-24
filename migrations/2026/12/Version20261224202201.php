<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224202201 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1578: index refresh_tokens on the username, add fos_user.sessions_ended_datetime';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_refresh_tokens_username ON refresh_tokens (username)');
        $this->addSql('ALTER TABLE fos_user ADD sessions_ended_datetime DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE fos_user DROP sessions_ended_datetime');
        $this->addSql('DROP INDEX idx_refresh_tokens_username ON refresh_tokens');
    }
}
