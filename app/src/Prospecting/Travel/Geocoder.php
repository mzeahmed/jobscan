<?php

declare(strict_types=1);

namespace App\Prospecting\Travel;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/** Base Adresse Nationale (service de géocodage de la Géoplateforme IGN), publique et sans clé. */
final readonly class Geocoder
{
    private const string URL = 'https://data.geopf.fr/geocodage/search';
    private const float MIN_SCORE = 0.5;

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /**
     * @return Point|null `null` : adresse introuvable ou trop incertaine
     *
     * @throws TravelException
     */
    public function locate(string $address, ?string $postalCode = null): ?Point
    {
        $query = trim(preg_replace('/\s+/u', ' ', $address) ?? '');
        if (mb_strlen($query) < 3) {
            return null;
        }

        try {
            $response = $this->httpClient->request('GET', self::URL, [
                'query' => ['q' => mb_substr($query, 0, 200), 'limit' => 1, ...($postalCode === null ? [] : ['postcode' => $postalCode])],
                'timeout' => 12,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            if ($status === 400) {
                return null;
            }

            if ($status !== 200) {
                throw new TravelException(sprintf('Géocodage (BAN) : erreur %d.', $status));
            }

            $feature = $response->toArray(false)['features'][0] ?? null;
        } catch (HttpException $e) {
            throw new TravelException('Géocodage (BAN) injoignable ou réponse illisible.', previous: $e);
        }

        $pair = $feature['geometry']['coordinates'] ?? null;
        if (!is_array($pair) || !is_numeric($pair[0] ?? null) || !is_numeric($pair[1] ?? null) || (float) ($feature['properties']['score'] ?? 0) < self::MIN_SCORE) {
            return null;
        }

        return new Point((float) $pair[1], (float) $pair[0], in_array($feature['properties']['type'] ?? null, ['housenumber', 'street'], true));
    }
}
