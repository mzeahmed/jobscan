<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection, lot 0 — table `prospecting_run` (file des tâches longues).
 *
 * Non destructive : une nouvelle table, aucune donnée existante touchée.
 */
final class Version20261215100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'prospecting_run';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE prospecting_run (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, status VARCHAR(20) NOT NULL, processed_count INTEGER NOT NULL, total_count INTEGER DEFAULT NULL, result CLOB DEFAULT NULL, error VARCHAR(500) DEFAULT NULL, started_at DATETIME DEFAULT NULL, heartbeat_at DATETIME DEFAULT NULL, finished_at DATETIME DEFAULT NULL, type VARCHAR(40) NOT NULL, parameters CLOB NOT NULL, created_at DATETIME NOT NULL)');
        $this->addSql('CREATE INDEX idx_prospecting_run_status ON prospecting_run (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE prospecting_run');
    }
}
