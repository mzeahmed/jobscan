<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/** API Géo (geo.api.gouv.fr), publique et sans clé : les communes d'un rayon. */
final readonly class GeoApiClient
{
    private const string BASE_URL = 'https://geo.api.gouv.fr/communes';
    private const float EARTH_RADIUS_KM = 6371.0;

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /**
     * @param list<string> $departments
     *
     * @return array<string, array{name: string, lat: float, lon: float}> par code commune
     *
     * @throws SireneException
     */
    public function communesWithinRadius(string $reference, float $radiusKm, array $departments): array
    {
        $found = $this->request(['nom' => $reference, 'fields' => 'centre', 'boost' => 'population']);
        $origin = self::coordinates($found[0] ?? null);
        if ($origin === null) {
            throw new SireneException('API Géo : commune de référence introuvable (voir PROSPECTING_REFERENCE_CITY).');
        }

        $communes = [];
        foreach ($departments as $department) {
            foreach ($this->request(['codeDepartement' => $department, 'fields' => 'nom,code,centre']) as $commune) {
                $centre = self::coordinates($commune);
                $code = $commune['code'] ?? null;
                $name = $commune['nom'] ?? null;
                // Le code entre dans la requête Sirene : seul un code commune bien formé est retenu.
                if ($centre === null || !is_string($name) || !is_string($code) || preg_match('/^(\d{5}|2[AB]\d{3})$/', $code) !== 1) {
                    continue;
                }

                if (self::distanceKm($origin, $centre) <= $radiusKm) {
                    $communes[$code] = ['name' => $name, ...$centre];
                }
            }
        }

        return $communes;
    }

    /**
     * @param array{lat: float, lon: float} $from
     * @param array{lat: float, lon: float} $to
     */
    public static function distanceKm(array $from, array $to): float
    {
        $a = sin(deg2rad($to['lat'] - $from['lat']) / 2) ** 2
            + cos(deg2rad($from['lat'])) * cos(deg2rad($to['lat'])) * sin(deg2rad($to['lon'] - $from['lon']) / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(sqrt($a));
    }

    /** @return array{lat: float, lon: float}|null */
    private static function coordinates(mixed $commune): ?array
    {
        $pair = is_array($commune) ? ($commune['centre']['coordinates'] ?? null) : null;

        return is_array($pair) && is_numeric($pair[0] ?? null) && is_numeric($pair[1] ?? null)
            ? ['lat' => (float) $pair[1], 'lon' => (float) $pair[0]]
            : null;
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<int|string, mixed>
     */
    private function request(array $query): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BASE_URL, ['query' => $query, 'timeout' => 15, 'max_redirects' => 0]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new SireneException(sprintf('API Géo : erreur %d.', $status));
            }

            return $response->toArray(false);
        } catch (HttpException $e) {
            throw new SireneException('API Géo injoignable ou réponse illisible.', previous: $e);
        }
    }
}
