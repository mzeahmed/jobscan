<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use App\Prospecting\CompanyNature;

/** Traduit un établissement Sirene. Écarte les établissements fermés, sans SIRET ou sans nom diffusable. */
final class EstablishmentMapper
{
    /** @param array<string, array{name: string, lat: float, lon: float}> $communes */
    public function map(mixed $establishment, array $communes = [], ?CompanyNature $nature = null): ?MappedEstablishment
    {
        if (!is_array($establishment)) {
            return null;
        }

        $siret = $establishment['siret'] ?? null;
        $period = $establishment['periodesEtablissement'][0] ?? [];
        if (!is_string($siret) || preg_match('/^\d{14}$/', $siret) !== 1 || ($period['etatAdministratifEtablissement'] ?? null) === 'F') {
            return null;
        }

        $unit = is_array($establishment['uniteLegale'] ?? null) ? $establishment['uniteLegale'] : [];
        $name = self::text($unit['denominationUniteLegale'] ?? $unit['denominationUsuelle1UniteLegale'] ?? null, 255)
            // Entrepreneur individuel : pas de dénomination, le nom de la personne.
            ?? self::text(trim(self::text($unit['prenom1UniteLegale'] ?? null, 100) . ' ' . self::text($unit['nomUniteLegale'] ?? null, 150)), 255);
        if ($name === null || in_array(mb_strtoupper($name), ['N/A', '[ND]', '[ND] [ND]'], true)) {
            return null;
        }

        $category = self::text($unit['categorieJuridiqueUniteLegale'] ?? null, 4);
        $nature ??= match (true) {
            isset(SireneReference::TOWN_HALL_CATEGORIES[$category ?? '']) => CompanyNature::TownHall,
            isset(SireneReference::ASSOCIATION_CATEGORIES[$category ?? '']) => CompanyNature::Association,
            default => CompanyNature::Company,
        };

        $address = is_array($establishment['adresseEtablissement'] ?? null) ? $establishment['adresseEtablissement'] : [];
        $line = implode(' ', array_filter(array_map(
            static fn (string $key): ?string => self::text($address[$key] ?? null, 100),
            ['numeroVoieEtablissement', 'indiceRepetitionEtablissement', 'typeVoieEtablissement', 'libelleVoieEtablissement'],
        )));
        $code = self::text($address['codeCommuneEtablissement'] ?? null, 5);
        $range = self::text($unit['trancheEffectifsUniteLegale'] ?? null, 2);
        $siren = self::text($establishment['siren'] ?? $unit['siren'] ?? null, 9);
        $founded = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) self::text($establishment['dateCreationEtablissement'] ?? null, 10));

        return new MappedEstablishment(
            $siret,
            $siren ?? substr($siret, 0, 9),
            $name,
            self::text($line, 255),
            self::text($address['codePostalEtablissement'] ?? null, 10),
            $communes[$code ?? '']['name'] ?? self::text($address['libelleCommuneEtablissement'] ?? null, 100),
            isset(SireneReference::EMPLOYEE_RANGES[$range ?? '']) ? $range : null,
            self::text($period['activitePrincipaleEtablissement'] ?? null, 10),
            $category,
            $nature,
            (bool) ($establishment['etablissementSiege'] ?? false),
            $founded === false ? null : $founded,
        );
    }

    private static function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
