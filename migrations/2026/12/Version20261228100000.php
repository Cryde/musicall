<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** The slots of a date poll in the band chat (#1646), and « Aucune ne me va ». */
final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1646: give an answer of a chat poll its date, and mark « none » and the slots kept';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_poll_option ADD start_datetime DATETIME DEFAULT NULL, ADD end_datetime DATETIME DEFAULT NULL, ADD is_all_day TINYINT DEFAULT 0 NOT NULL, ADD is_none TINYINT DEFAULT 0 NOT NULL, ADD is_kept TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_poll_option DROP start_datetime, DROP end_datetime, DROP is_all_day, DROP is_none, DROP is_kept');
    }
}
