<?php

declare(strict_types=1);

namespace App\Prospecting\Travel;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * Itinéraire IGN en voiture, le plus rapide. Les péages ne sont **pas** exclus : le service n'offre pas ce critère.
 * Seules les coordonnées des deux points sont envoyées.
 */
final readonly class RoutePlanner
{
    private const string URL = 'https://data.geopf.fr/navigation/itineraire';

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /**
     * @return array{minutes: float, km: float}|null `null` : aucun itinéraire
     *
     * @throws TravelException
     */
    public function route(Point $from, Point $to): ?array
    {
        try {
            $response = $this->httpClient->request('GET', self::URL, [
                'query' => [
                    'resource' => 'bdtopo-osrm',
                    'profile' => 'car',
                    'optimization' => 'fastest',
                    'start' => sprintf('%.6F,%.6F', $from->lon, $from->lat),
                    'end' => sprintf('%.6F,%.6F', $to->lon, $to->lat),
                    'timeUnit' => 'minute',
                    'distanceUnit' => 'kilometer',
                    'getSteps' => 'false',
                ],
                'timeout' => 25,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            if ($status === 400 || $status === 404) {
                return null;
            }

            if ($status !== 200) {
                throw new TravelException(sprintf('Itinéraire (IGN) : erreur %d.', $status));
            }

            $data = $response->toArray(false);
        } catch (HttpException $e) {
            throw new TravelException('Itinéraire (IGN) injoignable ou réponse illisible.', previous: $e);
        }

        return is_numeric($data['duration'] ?? null) && is_numeric($data['distance'] ?? null)
            ? ['minutes' => (float) $data['duration'], 'km' => (float) $data['distance']]
            : null;
    }
}
