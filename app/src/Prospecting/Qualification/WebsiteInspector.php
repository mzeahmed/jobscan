<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

use App\Provider\CollectionPolicy;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;

/**
 * Lit quelques pages du site **officiel** saisi pour une entreprise : l'accueil puis les pages carrière du même hôte.
 * Rien n'est conservé hormis les extraits qui justifient le score.
 *
 * L'adresse n'est pas fiable : http(s) sur les ports standards seulement, adresses privées et locales refusées, taille et
 * durée bornées, domaines interdits à la collecte respectés. Les redirections sont suivies une à une : chaque destination
 * passe les mêmes contrôles.
 */
final readonly class WebsiteInspector
{
    private const int MAX_PAGES = 4;
    private const int MAX_REDIRECTS = 2;
    private const int MAX_BYTES = 1_000_000;
    private const int MAX_TEXT = 20_000;
    private const float TOTAL_SECONDS = 20;
    private const array CAREER_PATHS = ['recrutement', 'carrieres', 'jobs'];

    private HttpClientInterface $httpClient;

    public function __construct(HttpClientInterface $httpClient, private CollectionPolicy $collection)
    {
        $this->httpClient = new NoPrivateNetworkHttpClient($httpClient);
    }

    /**
     * @return list<array{url: string, text: string}> pages lues ; vide si le site est illisible ou refusé
     */
    public function pages(string $website): array
    {
        $root = $this->safeUrl($website);
        if ($root === null) {
            return [];
        }

        // Hôte effectif : celui qui sert réellement l'accueil, après redirection.
        $host = null;
        $deadline = microtime(true) + self::TOTAL_SECONDS;
        $queue = [$root];
        $seen = [];
        $pages = [];
        $guessed = false;

        while (count($pages) < self::MAX_PAGES && microtime(true) < $deadline) {
            if ($queue === []) {
                // Aucun lien carrière n'a mené à une page : on tente les adresses usuelles, une seule fois.
                if ($guessed || count($pages) !== 1) {
                    break;
                }

                $guessed = true;
                $queue = array_map(static fn (string $path): string => rtrim($root, '/') . '/' . $path, self::CAREER_PATHS);
            }

            $url = array_shift($queue);
            if (isset($seen[$url])) {
                continue;
            }

            $seen[$url] = true;
            $page = $this->read($url);
            if ($page === null) {
                continue;
            }

            $finalHost = (string) parse_url($page['url'], PHP_URL_HOST);
            if ($host === null) {
                $host = strtolower($finalHost);
                $root = $this->safeUrl($page['url']) ?? $root;
            } elseif (strtolower($finalHost) !== $host || ($page['url'] !== $url && isset($seen[$page['url']]))) {
                // Redirigée ailleurs (autre site) ou vers une page déjà lue.
                continue;
            }

            $url = $page['url'];
            $seen[$url] = true;

            $pages[] = ['url' => $url, 'text' => $page['text']];
            foreach ($page['links'] as $link) {
                $safe = $this->safeUrl($link);
                if ($safe !== null && parse_url($safe, PHP_URL_HOST) === $host && preg_match('~/(recrutement|carri[eè]res?|jobs?|careers?|nous-rejoindre)(/|$)~iu', (string) parse_url($safe, PHP_URL_PATH)) === 1) {
                    $queue[] = $safe;
                }
            }
        }

        return $pages;
    }

    private function safeUrl(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || !in_array($parts['port'] ?? 443, [80, 443], true)) {
            return null;
        }

        $safe = strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . ($parts['path'] ?? '');

        return $this->collection->allows($safe) ? $safe : null;
    }

    /** @return array{url: string, text: string, links: list<string>}|null `url` : adresse finale, après redirection */
    private function read(string $url): ?array
    {
        try {
            for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; ++$redirects) {
                $response = $this->httpClient->request('GET', $url, [
                    'timeout' => 5,
                    'max_duration' => 8,
                    'max_redirects' => 0,
                    // Sans compression : la limite de taille porte sur ce qui sera réellement gardé en mémoire.
                    'headers' => ['User-Agent' => 'Jobscan', 'Accept' => 'text/html', 'Accept-Encoding' => 'identity'],
                    'on_progress' => static function (int $downloaded): void {
                        if ($downloaded > self::MAX_BYTES) {
                            throw new \RuntimeException('Page trop volumineuse.');
                        }
                    },
                ]);

                $status = $response->getStatusCode();
                if ($status < 300 || $status >= 400) {
                    break;
                }

                $location = self::resolve($url, $response->getHeaders(false)['location'][0] ?? '');
                if ($location === null || $this->safeUrl($location) === null) {
                    return null;
                }

                $url = $location;
            }

            if ($status !== 200 || !str_contains($response->getHeaders(false)['content-type'][0] ?? '', 'text/html')) {
                return null;
            }

            $document = \Dom\HTMLDocument::createFromString(substr($response->getContent(false), 0, self::MAX_BYTES), LIBXML_NOERROR);
            foreach (iterator_to_array($document->querySelectorAll('script, style, noscript, svg')) as $element) {
                $element->remove();
            }

            $links = [];
            foreach ($document->querySelectorAll('a[href]') as $link) {
                $resolved = self::resolve($url, (string) $link->getAttribute('href'));
                if ($resolved !== null) {
                    $links[] = $resolved;
                }
            }

            $text = preg_replace('/\s+/u', ' ', mb_scrub((string) $document->body?->textContent)) ?? '';

            return ['url' => $url, 'text' => mb_substr(trim($text), 0, self::MAX_TEXT), 'links' => $links];
        } catch (\Exception) {
            return null;
        }
    }

    /** Adresse absolue d'un lien ; `null` pour les ancres et les autres protocoles. */
    private static function resolve(string $page, string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#') || preg_match('~^(?!https?:)[a-z][a-z0-9+.-]*:~i', $href) === 1) {
            return null;
        }

        if (preg_match('~^https?://~i', $href) === 1) {
            return $href;
        }

        $parts = parse_url($page);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (str_starts_with($href, '//')) {
            return $parts['scheme'] . ':' . $href;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'];
        $folder = rtrim((string) preg_replace('~[^/]*$~', '', $parts['path'] ?? '/'), '/');

        return $origin . (str_starts_with($href, '/') ? $href : $folder . '/' . $href);
    }
}
