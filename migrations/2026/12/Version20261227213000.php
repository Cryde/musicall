<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Closing a poll of the band chat (#1645): who it asked, and which message gives its result. */
final class Version20261227213000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1645: keep who a closed poll asked, and mark the message that gives its result';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message ADD is_poll_result TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE chat_poll ADD asked_membership_ids JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message DROP is_poll_result');
        $this->addSql('ALTER TABLE chat_poll DROP asked_membership_ids');
    }
}
