<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Polls of the band chat: the poll, the answers it offers, the members' votes (#1644). */
final class Version20261227180313 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1644: create the chat poll tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE chat_poll (id CHAR(36) NOT NULL, kind VARCHAR(20) NOT NULL, allows_multiple TINYINT NOT NULL, allows_member_options TINYINT NOT NULL, hides_results TINYINT NOT NULL, results_shown_datetime DATETIME DEFAULT NULL, closed_datetime DATETIME DEFAULT NULL, message_id CHAR(36) NOT NULL, closed_by_id CHAR(36) DEFAULT NULL, UNIQUE INDEX UNIQ_22206704537A1329 (message_id), INDEX IDX_22206704E1FA7797 (closed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE chat_poll_option (id CHAR(36) NOT NULL, position SMALLINT NOT NULL, label VARCHAR(100) NOT NULL, poll_id CHAR(36) NOT NULL, added_by_id CHAR(36) DEFAULT NULL, INDEX IDX_89F1B4733C947C0F (poll_id), INDEX IDX_89F1B47355B127A4 (added_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('CREATE TABLE chat_poll_vote (id CHAR(36) NOT NULL, option_id CHAR(36) NOT NULL, membership_id CHAR(36) NOT NULL, UNIQUE INDEX chat_poll_vote_unique (option_id, membership_id), INDEX IDX_CBBB9CC5A7C41D6F (option_id), INDEX IDX_CBBB9CC51FB354CD (membership_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE chat_poll ADD CONSTRAINT FK_22206704537A1329 FOREIGN KEY (message_id) REFERENCES message (id)');
        $this->addSql('ALTER TABLE chat_poll ADD CONSTRAINT FK_22206704E1FA7797 FOREIGN KEY (closed_by_id) REFERENCES fos_user (id)');
        $this->addSql('ALTER TABLE chat_poll_option ADD CONSTRAINT FK_89F1B4733C947C0F FOREIGN KEY (poll_id) REFERENCES chat_poll (id)');
        $this->addSql('ALTER TABLE chat_poll_option ADD CONSTRAINT FK_89F1B47355B127A4 FOREIGN KEY (added_by_id) REFERENCES band_space_membership (id)');
        $this->addSql('ALTER TABLE chat_poll_vote ADD CONSTRAINT FK_CBBB9CC5A7C41D6F FOREIGN KEY (option_id) REFERENCES chat_poll_option (id)');
        $this->addSql('ALTER TABLE chat_poll_vote ADD CONSTRAINT FK_CBBB9CC51FB354CD FOREIGN KEY (membership_id) REFERENCES band_space_membership (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_poll DROP FOREIGN KEY FK_22206704537A1329');
        $this->addSql('ALTER TABLE chat_poll DROP FOREIGN KEY FK_22206704E1FA7797');
        $this->addSql('ALTER TABLE chat_poll_option DROP FOREIGN KEY FK_89F1B4733C947C0F');
        $this->addSql('ALTER TABLE chat_poll_option DROP FOREIGN KEY FK_89F1B47355B127A4');
        $this->addSql('ALTER TABLE chat_poll_vote DROP FOREIGN KEY FK_CBBB9CC5A7C41D6F');
        $this->addSql('ALTER TABLE chat_poll_vote DROP FOREIGN KEY FK_CBBB9CC51FB354CD');
        $this->addSql('DROP TABLE chat_poll');
        $this->addSql('DROP TABLE chat_poll_option');
        $this->addSql('DROP TABLE chat_poll_vote');
    }
}
