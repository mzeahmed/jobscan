<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection, lot 4 — relances d'une démarche.
 *
 * Non destructive : colonnes ajoutées à `outreach`, aucune donnée modifiée.
 */
final class Version20261219100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'outreach : relances';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE outreach ADD COLUMN follow_up_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE outreach ADD COLUMN follow_up_reminded_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE outreach ADD COLUMN follow_up_count INTEGER DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE outreach ADD COLUMN last_follow_up_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE outreach ADD COLUMN follow_up_blocked BOOLEAN DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE outreach DROP COLUMN follow_up_at');
        $this->addSql('ALTER TABLE outreach DROP COLUMN follow_up_reminded_at');
        $this->addSql('ALTER TABLE outreach DROP COLUMN follow_up_count');
        $this->addSql('ALTER TABLE outreach DROP COLUMN last_follow_up_at');
        $this->addSql('ALTER TABLE outreach DROP COLUMN follow_up_blocked');
    }
}
