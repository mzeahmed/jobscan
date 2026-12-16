<?php

declare(strict_types=1);

namespace App\Prospecting\Config;

use Symfony\Component\Yaml\Yaml;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * Charge `prospecting.yaml` dans le dossier du profil (fichier local, jamais versionné).
 *
 * La zone de recherche vient de l'environnement : `PROSPECTING_REFERENCE_CITY`, `PROSPECTING_RADIUS_KM`,
 * `PROSPECTING_DEPARTMENTS` (dans .env.local). Un ancien fichier qui contient encore `search.point_reference`,
 * `radius_km` ou `departments` reste lu, mais une variable renseignée l'emporte. Le schéma valide dans les deux cas.
 */
final readonly class ProspectingSettingsLoader
{
    public const string FILE = 'prospecting.yaml';

    /**
     * @param string $departments codes séparés par des virgules (« 75,93 »)
     */
    public function __construct(
        private string $directory,
        private string $referenceCity = '',
        private string $radiusKm = '',
        private string $departments = '',
    ) {
    }

    public function path(): string
    {
        return rtrim($this->directory, '/') . '/' . self::FILE;
    }

    /**
     * @return ProspectingSettings|null null si le fichier n'existe pas
     *
     * @throws InvalidSettingsException
     */
    public function load(): ?ProspectingSettings
    {
        if (!is_file($this->path())) {
            return null;
        }

        try {
            $data = Yaml::parseFile($this->path());
        } catch (ParseException $e) {
            throw new InvalidSettingsException(sprintf('%s : YAML invalide (ligne %d).', self::FILE, $e->getParsedLine()), previous: $e);
        }

        if (!is_array($data) || array_is_list($data)) {
            throw new InvalidSettingsException(sprintf('%s : le fichier doit contenir une table YAML (clé: valeur).', self::FILE));
        }

        $data = $this->withEnvironment($data);
        $search = $data['search'] ?? [];

        if (is_array($search) && (!isset($search['point_reference']) || !isset($search['departments']))) {
            throw new InvalidSettingsException('Zone de recherche absente : renseignez PROSPECTING_REFERENCE_CITY et PROSPECTING_DEPARTMENTS (et au besoin PROSPECTING_RADIUS_KM) dans .env.local.');
        }

        try {
            $config = new Processor()->processConfiguration(new ProspectingConfiguration(), [$data]);
        } catch (InvalidConfigurationException $e) {
            // Le message de Symfony peut recopier la valeur refusée : on ne garde que le champ et la consigne.
            $message = preg_replace('/:\s*("(?:[^"\\\\]|\\\\.)*"|\[.*\]|\{.*\}|-?[\d.]+|true|false|null)\s*$/s', '', $e->getMessage()) ?? '';

            throw new InvalidSettingsException(sprintf('%s : %s', self::FILE, $message), previous: $e);
        }

        $search = $config['search'];

        return new ProspectingSettings(
            trim((string) $search['point_reference']),
            (float) $search['radius_km'],
            array_values($search['departments']),
            array_values($search['naf_codes']),
            (bool) $search['include_town_halls'],
            (bool) $search['include_associations'],
            (string) $config['templates']['subject'],
            (string) $config['templates']['body'],
            (int) $config['follow_up']['first_delay_days'],
            (int) $config['follow_up']['second_delay_days'],
            (int) $config['follow_up']['max'],
            (string) $config['templates']['follow_up_subject'],
            (string) $config['templates']['follow_up_body'],
            $config['travel']['origin'] === null ? null : trim((string) $config['travel']['origin']),
        );
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private function withEnvironment(array $data): array
    {
        if (isset($data['search']) && !is_array($data['search'])) {
            return $data; // Le schéma refusera la section telle quelle.
        }

        $search = $data['search'] ?? [];
        $city = trim($this->referenceCity);
        $radius = trim($this->radiusKm);
        $departments = array_values(array_filter(array_map(trim(...), explode(',', $this->departments)), static fn (string $d): bool => $d !== ''));

        if ($city !== '') {
            $search['point_reference'] = $city;
        }

        if ($radius !== '') {
            $search['radius_km'] = is_numeric($radius) ? (float) $radius : $radius;
        }

        if ($departments !== []) {
            $search['departments'] = $departments;
        }

        if ($search !== []) {
            $data['search'] = $search;
        }

        return $data;
    }
}
