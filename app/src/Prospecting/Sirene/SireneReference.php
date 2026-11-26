<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

/** Nomenclatures INSEE utilisées par le scan. */
final class SireneReference
{
    /** Codes NAF utilisés quand `naf_codes` est vide. */
    public const array DEFAULT_NAF_CODES = [
        '62.01Z' => 'Programmation informatique',
        '62.02A' => 'Conseil en systèmes et logiciels informatiques',
        '62.02B' => 'Tierce maintenance de systèmes informatiques',
        '62.03Z' => 'Gestion d\'installations informatiques',
        '62.09Z' => 'Autres activités informatiques',
        '63.11Z' => 'Traitement de données, hébergement',
        '58.29C' => 'Édition de logiciels applicatifs',
        '71.12B' => 'Ingénierie, études techniques',
    ];

    /** Catégories juridiques des mairies (PHP convertit ces clés en entiers). */
    public const array TOWN_HALL_CATEGORIES = ['7210' => 'Commune et commune nouvelle'];

    public const array ASSOCIATION_CATEGORIES = [
        '9220' => 'Association déclarée',
        '9221' => 'Association déclarée d\'insertion par l\'économique',
        '9222' => 'Association déclarée reconnue d\'utilité publique',
        '9230' => 'Association de droit local',
        '9260' => 'Association de droit étranger',
    ];

    /** Tranches d'effectif. `NN` (non renseigné) n'y figure pas : une valeur inconnue reste inconnue. */
    public const array EMPLOYEE_RANGES = [
        '00' => '0 salarié',
        '01' => '1 ou 2 salariés',
        '02' => '3 à 5 salariés',
        '03' => '6 à 9 salariés',
        '11' => '10 à 19 salariés',
        '12' => '20 à 49 salariés',
        '21' => '50 à 99 salariés',
        '22' => '100 à 199 salariés',
        '31' => '200 à 249 salariés',
        '32' => '250 à 499 salariés',
        '41' => '500 à 999 salariés',
        '42' => '1 000 à 1 999 salariés',
        '51' => '2 000 à 4 999 salariés',
        '52' => '5 000 à 9 999 salariés',
        '53' => '10 000 salariés et plus',
    ];

    public static function employeeRangeLabel(?string $code): ?string
    {
        return self::EMPLOYEE_RANGES[$code ?? ''] ?? null;
    }
}
