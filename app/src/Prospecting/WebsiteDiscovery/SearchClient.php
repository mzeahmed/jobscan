<?php

declare(strict_types=1);

namespace App\Prospecting\WebsiteDiscovery;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * Une recherche web ponctuelle sur votre instance SearXNG, à votre demande. Distinct de la collecte d'offres : ni
 * filtre de bruit, ni filtre de date, ni cache. La requête n'est jamais journalisée (elle peut contenir un nom).
 */
final readonly class SearchClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private string $baseUrl,
    ) {
    }

    /**
     * @return list<array{url: string, title: string, content: string}>
     *
     * @throws SearchException
     */
    public function search(string $query): array
    {
        if (trim($this->baseUrl) === '') {
            throw new SearchException('SEARXNG_URL n\'est pas configuré : saisissez le site à la main.');
        }

        try {
            $response = $this->httpClient->request('GET', rtrim($this->baseUrl, '/') . '/search', [
                'query' => ['q' => $query, 'format' => 'json', 'language' => 'fr-FR'],
                'headers' => ['Accept' => 'application/json', 'User-Agent' => 'Jobscan'],
                'timeout' => 10,
                'max_duration' => 15,
                'max_redirects' => 0,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new SearchException(sprintf('SearXNG : erreur %d. Saisissez le site à la main ou réessayez.', $response->getStatusCode()));
            }

            $data = $response->toArray(false);
        } catch (HttpException $e) {
            throw new SearchException('SearXNG injoignable ou réponse illisible. Saisissez le site à la main ou réessayez.', previous: $e);
        }

        $results = [];
        foreach ((array) ($data['results'] ?? []) as $result) {
            if (is_array($result) && is_string($result['url'] ?? null)) {
                $text = static fn (mixed $value): string => is_string($value) ? mb_substr($value, 0, 1000) : '';
                $results[] = ['url' => $result['url'], 'title' => $text($result['title'] ?? null), 'content' => $text($result['content'] ?? null)];
            }
        }

        // Aucun résultat parce que les moteurs ont refusé : ce n'est pas « cette entreprise n'a pas de site ».
        if ($results === [] && ($data['unresponsive_engines'] ?? []) !== []) {
            throw new SearchException('Les moteurs de recherche n\'ont pas répondu. Saisissez le site à la main ou réessayez plus tard.');
        }

        return $results;
    }
}
