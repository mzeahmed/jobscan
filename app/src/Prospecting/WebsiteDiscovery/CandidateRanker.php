<?php

declare(strict_types=1);

namespace App\Prospecting\WebsiteDiscovery;

use App\Processor\DomainFilter;
use App\Provider\CollectionPolicy;
use Symfony\Component\String\UnicodeString;

/**
 * Classe des résultats de recherche en sites **possibles** d'une entreprise, avec leurs raisons. Déterministe. Rien ne
 * prouve qu'un site appartient à l'entreprise : c'est toujours vous qui choisissez.
 */
final readonly class CandidateRanker
{
    private const int MAX_CANDIDATES = 5;

    /** Annuaires, réseaux sociaux, plateformes d'offres et médias : jamais le site d'une entreprise. */
    private const array NOT_OFFICIAL = [
        'societe.com', 'pappers.fr', 'verif.com', 'manageo.fr', 'infogreffe.fr', 'societeinfo.com', 'score3.fr', 'b-reputation.com',
        'annuaire-entreprises.data.gouv.fr', 'pagesjaunes.fr', 'kompass.com', 'europages.fr', 'mappy.com', 'yelp.com', 'yelp.fr',
        'tripadvisor.com', 'tripadvisor.fr', 'linkedin.com', 'facebook.com', 'instagram.com', 'twitter.com', 'x.com', 'youtube.com',
        'tiktok.com', 'pinterest.com', 'viadeo.com', 'indeed.com', 'indeed.fr', 'glassdoor.com', 'glassdoor.fr', 'hellowork.com',
        'welcometothejungle.com', 'apec.fr', 'francetravail.fr', 'google.com', 'wikipedia.org', 'lefigaro.fr', 'lesechos.fr',
        'capital.fr', 'journaldunet.com', 'dnb.com', 'infonet.fr', 'bottin.fr', 'xerfi.com', 'welipro.com', 'vie-economique.com',
        'lescomptes.com', 'net1901.org', 'pagesentreprises.fr', 'jooble.org', 'meilleur-artisan.com', 'usinenouvelle.com',
        'batiweb.com', 'engagement-jeunes.com', 'opqibi.com', 'cee.fr', 'bodacc.fr', 'legifrance.gouv.fr', 'scribd.com',
    ];

    /** Sous-domaines de recrutement : on propose le site principal. */
    private const string CAREER_SUBDOMAIN = '/^(?:jobs?|careers?|carri[e]res?|recrutement|emploi|talents?|join|cvcatcher)\.(?=[^.]+\.[^.]+)/';

    /** Mots qui n'identifient pas une entreprise. */
    private const array IGNORED_WORDS = [
        'sas', 'sasu', 'sarl', 'eurl', 'sci', 'scop', 'snc', 'selarl', 'selas', 'gie', 'earl', 'eirl', 'societe', 'groupe',
        'les', 'des', 'the', 'and', 'commune', 'mairie', 'ville', 'association',
    ];

    /** @param list<string> $excludedDomains vos exclusions métier */
    public function __construct(
        private CollectionPolicy $collection,
        private array $excludedDomains = [],
    ) {
    }

    /**
     * @param list<array{url: string, title: string, content: string}> $results
     *
     * @return list<array{url: string, title: string, confidence: 'high'|'medium'|'low', reasons: list<string>}>
     */
    public function rank(string $name, ?string $commune, array $results): array
    {
        $words = self::words($name);
        $tokens = array_values(array_filter($words, static fn (string $w): bool => strlen($w) >= 3 && !in_array($w, self::IGNORED_WORDS, true))) ?: $words;
        if ($tokens === []) {
            return [];
        }

        $town = implode(' ', self::words((string) $commune));
        $found = [];
        foreach ($results as $result) {
            $parts = parse_url(trim($result['url']));
            if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
                || isset($parts['user']) || isset($parts['pass']) || !in_array($parts['port'] ?? 443, [80, 443], true)) {
                continue;
            }

            $host = strtolower($parts['host']);
            $main = preg_replace(self::CAREER_SUBDOMAIN, '', $host) ?? $host;
            $rewritten = $main !== $host;
            $host = $main;
            $url = strtolower($parts['scheme']) . '://' . $host . '/';
            if (preg_match('/^[a-z0-9.-]+\.[a-z0-9-]{2,}$/', $host) !== 1 || filter_var($host, FILTER_VALIDATE_IP) !== false
                || !$this->collection->allows($url) || DomainFilter::matches($url, [...self::NOT_OFFICIAL, ...$this->excludedDomains])) {
                continue;
            }

            $key = preg_replace('/^www\./', '', $host) ?? $host;
            $labels = explode('.', $key);
            array_pop($labels);
            $domain = str_replace('-', '', implode('', $labels));
            $title = self::words($result['title']);

            $reasons = [];
            if ($domain === implode('', $tokens)) {
                $reasons[] = 'domain_exact';
            } elseif (array_any($tokens, static fn (string $t): bool => strlen($t) >= 4 && str_contains($domain, $t))) {
                $reasons[] = 'domain_partial';
            }

            if (array_diff($tokens, $title) === []) {
                $reasons[] = 'title';
            }

            // Sans le nom dans le domaine ou le titre, le résultat parle d'autre chose.
            if ($reasons === []) {
                continue;
            }

            if ($town !== '' && str_contains(' ' . implode(' ', self::words($result['title'] . ' ' . $result['content'])) . ' ', ' ' . $town . ' ')) {
                $reasons[] = 'commune';
            }

            if (!$rewritten && in_array($parts['path'] ?? '', ['', '/'], true)) {
                $reasons[] = 'homepage';
            }

            $found[$key] ??= ['url' => $url, 'title' => mb_substr($result['title'], 0, 200), 'reasons' => []];
            $found[$key]['reasons'] = array_values(array_unique([...$found[$key]['reasons'], ...$reasons]));
        }

        $weights = ['domain_exact' => 5, 'domain_partial' => 3, 'title' => 2, 'commune' => 3, 'homepage' => 1];
        $score = static fn (array $reasons): int => array_sum(array_map(static fn (string $r): int => $weights[$r], $reasons));
        // Un domaine qui porte le nom passe toujours devant une page tierce qui ne fait que le citer.
        $inDomain = static fn (array $reasons): bool => array_intersect($reasons, ['domain_exact', 'domain_partial']) !== [];
        uksort($found, static fn (string $a, string $b): int => [$inDomain($found[$b]['reasons']), $score($found[$b]['reasons']), $a]
            <=> [$inDomain($found[$a]['reasons']), $score($found[$a]['reasons']), $b]);

        return array_values(array_map(static function (array $candidate) use ($inDomain): array {
            $confidence = !$inDomain($candidate['reasons']) ? 'low' : (in_array('commune', $candidate['reasons'], true) ? 'high' : 'medium');

            return ['url' => $candidate['url'], 'title' => $candidate['title'], 'confidence' => $confidence, 'reasons' => $candidate['reasons']];
        }, array_slice($found, 0, self::MAX_CANDIDATES)));
    }

    /** @return list<string> mots sans accents, en minuscules */
    private static function words(string $text): array
    {
        $ascii = new UnicodeString(mb_scrub($text))->ascii()->lower()->toString();

        return preg_split('/[^a-z0-9]+/', $ascii, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
