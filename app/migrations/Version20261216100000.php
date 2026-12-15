<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection, lot 1 — table `company`.
 *
 * Non destructive : une nouvelle table, aucune donnée existante touchée.
 */
final class Version20261216100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'company';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE company (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, status VARCHAR(20) NOT NULL, website VARCHAR(255) DEFAULT NULL, notes CLOB DEFAULT NULL, updated_at DATETIME NOT NULL, siret VARCHAR(14) NOT NULL, siren VARCHAR(9) NOT NULL, name VARCHAR(255) NOT NULL, nature VARCHAR(20) NOT NULL, created_at DATETIME NOT NULL, address VARCHAR(255) DEFAULT NULL, postal_code VARCHAR(10) DEFAULT NULL, commune VARCHAR(100) DEFAULT NULL, employee_range VARCHAR(2) DEFAULT NULL, naf_code VARCHAR(10) DEFAULT NULL, legal_category VARCHAR(4) DEFAULT NULL, headquarters BOOLEAN NOT NULL, founded_at DATE DEFAULT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_company_siret ON company (siret)');
        $this->addSql('CREATE INDEX idx_company_commune ON company (commune)');
        $this->addSql('CREATE INDEX idx_company_status ON company (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE company');
    }
}
