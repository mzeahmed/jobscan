<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use App\Prospecting\CompanyNature;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * Recherche d'un siège par nom ou SIRET sur l'API publique « Recherche d'Entreprises » (sans clé). Seul le texte
 * recherché est envoyé. Rien n'est enregistré ici : l'utilisateur confirme l'entreprise.
 */
final readonly class RegistrySearch
{
    private const string URL = 'https://recherche-entreprises.api.gouv.fr/search';

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /**
     * @return list<MappedEstablishment> sièges d'entreprises actives
     *
     * @throws SireneException
     */
    public function search(string $query): array
    {
        try {
            $response = $this->httpClient->request('GET', self::URL, ['query' => ['q' => $query, 'per_page' => 8], 'timeout' => 20, 'max_redirects' => 0]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new SireneException(sprintf('Recherche d\'Entreprises : erreur %d, réessayez plus tard.', $status));
            }

            $data = $response->toArray(false);
        } catch (HttpException $e) {
            throw new SireneException('Recherche d\'Entreprises injoignable ou réponse illisible.', previous: $e);
        }

        $found = [];
        foreach ((array) ($data['results'] ?? []) as $result) {
            $mapped = is_array($result) ? self::map($result) : null;
            if ($mapped !== null) {
                $found[] = $mapped;
            }
        }

        return $found;
    }

    /** @param array<mixed> $result */
    private static function map(array $result): ?MappedEstablishment
    {
        $head = is_array($result['siege'] ?? null) ? $result['siege'] : [];
        $text = static fn (mixed $value, int $max): ?string => is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
        $siret = $text($head['siret'] ?? null, 14);
        $name = $text($result['nom_complet'] ?? $result['nom_raison_sociale'] ?? null, 255);
        if ($siret === null || preg_match('/^\d{14}$/', $siret) !== 1 || $name === null || ($result['etat_administratif'] ?? 'A') !== 'A') {
            return null;
        }

        $category = $text($result['nature_juridique'] ?? null, 4);
        $range = $text($result['tranche_effectif_salarie'] ?? null, 2);
        $founded = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $text($result['date_creation'] ?? null, 10));
        $postalCode = $text($head['code_postal'] ?? null, 10);
        $address = $text($head['adresse'] ?? null, 255);
        // L'adresse du registre finit par « code postal COMMUNE », affichés à part.
        if ($address !== null && $postalCode !== null && ($position = mb_strpos($address, $postalCode)) !== false) {
            $address = $text(mb_substr($address, 0, $position), 255);
        }

        return new MappedEstablishment(
            $siret,
            substr($siret, 0, 9),
            $name,
            $address,
            $postalCode,
            $text($head['libelle_commune'] ?? null, 100),
            isset(SireneReference::EMPLOYEE_RANGES[$range ?? '']) ? $range : null,
            $text($head['activite_principale'] ?? null, 10),
            $category,
            match (true) {
                isset(SireneReference::TOWN_HALL_CATEGORIES[$category ?? '']) => CompanyNature::TownHall,
                isset(SireneReference::ASSOCIATION_CATEGORIES[$category ?? '']) => CompanyNature::Association,
                default => CompanyNature::Company,
            },
            true,
            $founded === false ? null : $founded,
        );
    }
}
