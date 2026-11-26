<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * Dirigeants d'une entreprise par l'API publique « Recherche d'Entreprises » (sans clé). Seul le SIREN est envoyé.
 * Rien n'est enregistré ici : l'utilisateur choisit.
 */
final readonly class OfficerLookup
{
    private const string URL = 'https://recherche-entreprises.api.gouv.fr/search';

    /** Ordre de pertinence pour une candidature. */
    private const array ROLE_RANKS = [
        '/pr[ée]sident[- ]directeur g[ée]n[ée]ral|\bpdg\b/iu' => 100,
        '/pr[ée]sident/iu' => 90,
        '/directeur g[ée]n[ée]ral|\bdg\b/iu' => 80,
        '/g[ée]rant/iu' => 75,
        '/fondateur/iu' => 70,
        '/directeur/iu' => 50,
        '/associ[ée]/iu' => 30,
        '/administrateur/iu' => 10,
    ];

    /** Fonctions de contrôle ou de procédure : jamais un interlocuteur pour une candidature. */
    private const string IGNORED_ROLES = '/commissaire aux comptes|liquidateur|mandataire judiciaire/iu';

    public function __construct(private HttpClientInterface $httpClient)
    {
    }

    /**
     * @return list<Officer> personnes physiques, la plus pertinente d'abord
     *
     * @throws SireneException
     */
    public function find(string $siren): array
    {
        try {
            $response = $this->httpClient->request('GET', self::URL, ['query' => ['q' => $siren, 'per_page' => 1], 'timeout' => 20, 'max_redirects' => 0]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                throw new SireneException(sprintf('Recherche d\'Entreprises : erreur %d, réessayez plus tard.', $status));
            }

            $data = $response->toArray(false);
        } catch (HttpException $e) {
            throw new SireneException('Recherche d\'Entreprises injoignable ou réponse illisible.', previous: $e);
        }

        $result = $data['results'][0] ?? null;
        if (!is_array($result) || ($result['siren'] ?? null) !== $siren) {
            return [];
        }

        $ranked = [];
        foreach ((array) ($result['dirigeants'] ?? []) as $officer) {
            if (!is_array($officer) || ($officer['type_dirigeant'] ?? null) !== 'personne physique') {
                continue;
            }

            $role = is_string($officer['qualite'] ?? null) ? mb_substr(trim($officer['qualite']), 0, 150) : '';
            $lastName = self::name($officer['nom'] ?? null);
            $firstName = explode(' ', self::name($officer['prenoms'] ?? null))[0];
            if ($firstName === '' || $lastName === '' || preg_match(self::IGNORED_ROLES, $role) === 1) {
                continue;
            }

            $rank = 5;
            foreach (self::ROLE_RANKS as $pattern => $score) {
                if (preg_match($pattern, $role) === 1) {
                    $rank = $score;

                    break;
                }
            }

            $ranked[] = [$rank, new Officer($firstName, $lastName, $role === '' ? null : $role)];
        }

        usort($ranked, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_column($ranked, 1);
    }

    /** Retire la forme répétée entre parenthèses (« DUPONT (DUPONT) ») et met en casse de nom. */
    private static function name(mixed $value): string
    {
        $value = is_string($value) ? trim(preg_replace('/\(.*?\)/u', '', $value) ?? '') : '';

        return mb_substr(mb_convert_case($value, MB_CASE_TITLE), 0, 100);
    }
}
