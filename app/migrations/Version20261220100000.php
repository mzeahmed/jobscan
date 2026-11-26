<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection, lot 5 — score d'après le site officiel.
 *
 * Non destructive : colonnes ajoutées à `company`, aucune donnée modifiée.
 */
final class Version20261220100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'company : qualification';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company ADD COLUMN qualification_score INTEGER DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD COLUMN qualification_details CLOB DEFAULT NULL');
        $this->addSql('ALTER TABLE company ADD COLUMN qualified_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE company DROP COLUMN qualification_score');
        $this->addSql('ALTER TABLE company DROP COLUMN qualification_details');
        $this->addSql('ALTER TABLE company DROP COLUMN qualified_at');
    }
}
