<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Prospection — position et trajet d'une entreprise.
 *
 * Non destructive : colonnes ajoutées à `company`, aucune donnée modifiée.
 */
final class Version20261221100000 extends AbstractMigration
{
    private const array COLUMNS = [
        'latitude' => 'DOUBLE PRECISION',
        'longitude' => 'DOUBLE PRECISION',
        'location_precise' => 'BOOLEAN',
        'travel_minutes' => 'DOUBLE PRECISION',
        'travel_km' => 'DOUBLE PRECISION',
        'travel_origin' => 'VARCHAR(64)',
    ];

    public function getDescription(): string
    {
        return 'company : position et trajet';
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $name => $type) {
            $this->addSql(sprintf('ALTER TABLE company ADD COLUMN %s %s DEFAULT NULL', $name, $type));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $name) {
            $this->addSql(sprintf('ALTER TABLE company DROP COLUMN %s', $name));
        }
    }
}
