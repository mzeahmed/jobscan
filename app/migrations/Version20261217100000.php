<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection, lot 2 — tables `company_contact` et `contact_opposition`.
 *
 * Non destructive : de nouvelles tables, aucune donnée existante touchée.
 */
final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'company_contact, contact_opposition';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE company_contact (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, first_name VARCHAR(100) DEFAULT NULL, last_name VARCHAR(100) DEFAULT NULL, role VARCHAR(150) DEFAULT NULL, email VARCHAR(180) DEFAULT NULL, email_fingerprint VARCHAR(64) DEFAULT NULL, linkedin_url VARCHAR(255) DEFAULT NULL, updated_at DATETIME NOT NULL, source VARCHAR(30) NOT NULL, created_at DATETIME NOT NULL, company_id INTEGER NOT NULL, CONSTRAINT FK_6C30FCEF979B1AD6 FOREIGN KEY (company_id) REFERENCES company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE)');
        $this->addSql('CREATE INDEX idx_company_contact_company ON company_contact (company_id)');
        $this->addSql('CREATE INDEX idx_company_contact_email ON company_contact (email_fingerprint)');
        $this->addSql('CREATE TABLE contact_opposition (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, fingerprint VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_contact_opposition ON contact_opposition (fingerprint)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE company_contact');
        $this->addSql('DROP TABLE contact_opposition');
    }
}
