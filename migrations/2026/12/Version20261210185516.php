<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A reaction takes any emoji, keyed by its code points (#1477), and carries when it was left, which
 * orders the chips. An existing reaction takes its message's time, so every old message keeps its
 * order: the tie falls back to the quick picks' order, which is the one it had.
 *
 * The default stays on the column: the release still serving during the deploy inserts without it.
 */
final class Version20261210185516 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'M-1477: message_reaction takes any emoji key and a creation_datetime';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE message_reaction CHANGE emoji emoji VARCHAR(64) NOT NULL, ADD creation_datetime DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('UPDATE message_reaction reaction INNER JOIN message ON message.id = reaction.message_id SET reaction.creation_datetime = message.creation_datetime');
    }

    /** The earlier code only reads the eight slugs, so a reaction with any other emoji goes. */
    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM message_reaction WHERE emoji NOT IN ('thumbs_up', 'thumbs_down', 'heart', 'laugh', 'party', 'fire', 'guitar', 'check')");
        $this->addSql('ALTER TABLE message_reaction DROP creation_datetime, CHANGE emoji emoji VARCHAR(20) NOT NULL');
    }
}
