<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * API Sirene de l'INSEE (établissements). Limitée à 30 appels par minute : une pause précède chaque appel.
 *
 * La clé voyage dans un en-tête : aucune redirection n'est suivie.
 */
final readonly class SireneClient
{
    private const string BASE_URL = 'https://api.insee.fr/api-sirene/3.11/siret';
    private const int MAX_RATE_LIMIT_RETRIES = 5;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $apiKey,
        private float $pauseSeconds = 2.5,
        private float $rateLimitPauseSeconds = 5,
        private int $pageSize = 1000,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * @param list<string> $nafCodes
     * @param list<string> $communes
     */
    public static function nafQuery(array $nafCodes, array $communes): string
    {
        return sprintf(
            'periode(activitePrincipaleEtablissement:(%s) AND etatAdministratifEtablissement:A) AND codeCommuneEtablissement:(%s)',
            implode(' OR ', $nafCodes),
            implode(' OR ', $communes),
        );
    }

    /**
     * @param list<string> $categories
     * @param list<string> $communes
     */
    public static function categoryQuery(array $categories, array $communes, bool $employersOnly = false): string
    {
        return sprintf(
            'periode(etatAdministratifEtablissement:A) AND codeCommuneEtablissement:(%s) AND categorieJuridiqueUniteLegale:(%s)%s',
            implode(' OR ', $communes),
            implode(' OR ', $categories),
            $employersOnly ? ' AND caractereEmployeurUniteLegale:O' : '',
        );
    }

    /**
     * Interroge un lot de communes, page par page. Si Sirene refuse la requête, le lot est coupé en deux jusqu'à isoler
     * la commune fautive.
     *
     * @param \Closure(list<string>): string $query requête pour un lot de communes
     * @param list<string> $communes
     * @param \Closure(list<mixed>): void $onPage appelé à chaque page : rien n'est accumulé
     *
     * @return int nombre de communes que Sirene a refusées
     *
     * @throws SireneException
     */
    public function search(\Closure $query, array $communes, \Closure $onPage): int
    {
        try {
            $this->pages($query($communes), $onPage);

            return 0;
        } catch (RejectedQueryException) {
            if (count($communes) === 1) {
                return 1;
            }

            $half = intdiv(count($communes), 2);

            return $this->search($query, array_slice($communes, 0, $half), $onPage)
                + $this->search($query, array_slice($communes, $half), $onPage);
        }
    }

    /** @param \Closure(list<mixed>): void $onPage */
    private function pages(string $query, \Closure $onPage): void
    {
        if (!$this->isConfigured()) {
            throw new SireneException('INSEE_TOKEN n\'est pas configuré : Sirene ne peut pas être interrogé.');
        }

        $cursor = '*';
        $retries = 0;
        $seen = 0;

        while (true) {
            $this->pause($this->pauseSeconds);

            try {
                $response = $this->httpClient->request('GET', self::BASE_URL, [
                    'headers' => ['X-INSEE-Api-Key-Integration' => $this->apiKey],
                    'query' => ['q' => $query, 'nombre' => $this->pageSize, 'curseur' => $cursor],
                    'timeout' => 30,
                    'max_redirects' => 0,
                ]);
                $status = $response->getStatusCode();

                if ($status === 429) {
                    if (++$retries > self::MAX_RATE_LIMIT_RETRIES) {
                        throw new SireneException('Sirene : limite de débit atteinte, réessayez plus tard.');
                    }

                    $this->pause($this->rateLimitPauseSeconds);

                    continue;
                }

                // Convention de la recherche Sirene : 404 signifie « aucun résultat ».
                if ($status === 404) {
                    return;
                }

                if ($status === 400) {
                    throw new RejectedQueryException('Sirene : requête refusée.');
                }

                if ($status === 401 || $status === 403) {
                    throw new SireneException(sprintf('Sirene : accès refusé (%d), vérifiez INSEE_TOKEN et l\'abonnement à l\'API.', $status));
                }

                if ($status !== 200) {
                    throw new SireneException(sprintf('Sirene : erreur %d.', $status));
                }

                $data = $response->toArray(false);
            } catch (HttpException $e) {
                throw new SireneException('Sirene injoignable ou réponse illisible.', previous: $e);
            }

            $page = is_array($data['etablissements'] ?? null) ? array_values($data['etablissements']) : [];
            $seen += count($page);
            if ($page !== []) {
                $onPage($page);
            }

            $next = $data['header']['curseurSuivant'] ?? null;
            if (!is_string($next) || $next === $cursor || $seen >= (int) ($data['header']['total'] ?? 0)) {
                return;
            }

            $cursor = $next;
        }
    }

    private function pause(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) ($seconds * 1_000_000));
        }
    }
}
