<?php

declare(strict_types=1);

namespace App\Tests\Support;

/** Établissements fictifs, limités aux champs de Sirene que Jobscan lit. */
final class SireneFixtures
{
    /** @return array<string, mixed> */
    public static function establishment(string $siret, string $name = 'Exemple SAS', string $state = 'A'): array
    {
        return [
            'siret' => $siret,
            'siren' => substr($siret, 0, 9),
            'dateCreationEtablissement' => '2020-01-15',
            'etablissementSiege' => true,
            'periodesEtablissement' => [['etatAdministratifEtablissement' => $state, 'activitePrincipaleEtablissement' => '62.01Z']],
            'uniteLegale' => ['denominationUniteLegale' => $name, 'trancheEffectifsUniteLegale' => '12', 'categorieJuridiqueUniteLegale' => '5710'],
            'adresseEtablissement' => [
                'numeroVoieEtablissement' => '10',
                'typeVoieEtablissement' => 'RUE',
                'libelleVoieEtablissement' => 'DE LA REPUBLIQUE',
                'codePostalEtablissement' => '13001',
                'codeCommuneEtablissement' => '13055',
            ],
        ];
    }
}
