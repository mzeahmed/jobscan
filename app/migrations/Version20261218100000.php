<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection, lot 3 — tables `outreach` et `outreach_status_change`.
 *
 * Non destructive : de nouvelles tables, aucune donnée existante touchée.
 */
final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'outreach, outreach_status_change';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE outreach (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, status VARCHAR(20) NOT NULL, status_changed_at DATETIME NOT NULL, sent_at DATETIME DEFAULT NULL, responded_at DATETIME DEFAULT NULL, cv_version_id VARCHAR(100) DEFAULT NULL, cv_version_label VARCHAR(255) DEFAULT NULL, channel VARCHAR(20) DEFAULT NULL, notes CLOB DEFAULT NULL, updated_at DATETIME NOT NULL, target_role VARCHAR(150) NOT NULL, subject VARCHAR(255) NOT NULL, body CLOB NOT NULL, hook CLOB DEFAULT NULL, created_at DATETIME NOT NULL, company_id INTEGER NOT NULL, contact_id INTEGER DEFAULT NULL, CONSTRAINT FK_894C19A2979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE, CONSTRAINT FK_894C19A2E7A1254A FOREIGN KEY (contact_id) REFERENCES company_contact (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_outreach_company ON outreach (company_id)');
        $this->addSql('CREATE INDEX idx_outreach_contact ON outreach (contact_id)');
        $this->addSql('CREATE TABLE outreach_status_change (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, from_status VARCHAR(20) DEFAULT NULL, to_status VARCHAR(20) NOT NULL, note VARCHAR(500) DEFAULT NULL, changed_at DATETIME NOT NULL, outreach_id INTEGER NOT NULL, CONSTRAINT FK_F763188D58D7E814 FOREIGN KEY (outreach_id) REFERENCES outreach (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_outreach_status_change_outreach ON outreach_status_change (outreach_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE outreach_status_change');
        $this->addSql('DROP TABLE outreach');
    }
}
