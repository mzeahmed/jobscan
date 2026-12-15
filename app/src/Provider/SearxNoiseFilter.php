<?php

declare(strict_types=1);

namespace App\Provider;

/**
 * Écarte les résultats SearXNG manifestement hors-sujet avant qu'ils n'atteignent le pipeline.
 *
 * La détection se fait en deux passes sur le texte concaténé (titre + URL + description) :
 *   1. Présence d'un pattern bloquant (tutoriels, docs, Wikipedia…) → rejeté
 *   2. Absence de tout signal emploi (job, emploi, freelance, CDI…) → rejeté
 *
 * Un résultat sans pattern bloquant mais avec au moins un signal emploi est
 * considéré comme potentiellement pertinent.
 *
 * Les deux listes sont surchargées à l'exécution par `app.profile.searx_blocked_patterns`
 * et `app.profile.searx_job_signals` (voir `config/packages/jobscan.yaml`). Les constantes
 * ci-dessous ne servent que de repli hors conteneur (tests, instanciation directe).
 */
final readonly class SearxNoiseFilter
{
    /** @var list<string> */
    public const array DEFAULT_BLOCKED_PATTERNS = [
        'tutorial',
        'cours',
        'formation',
        'manual',
        'documentation',
        'wikipedia',
        'youtube.com',
        'openclassrooms.com',
        'w3schools.com',
        'geeksforgeeks.org',
        'php.net',
        'github.com/php',
    ];

    /** @var list<string> */
    /**
     * Titres des pages de listes (« 404 offres d'emploi », « PHP Jobs | … », « Missions freelance et emplois ») :
     * ce ne sont pas des offres. Le pluriel les distingue ; une offre isolée dit « offre », « emploi » ou « mission ».
     */
    public const array LISTING_TITLE_PATTERNS = [
        '/\b(?:offres|emplois|jobs|missions|postes|annonces|positions)\b/iu',
        '/\bemploi\(s\)/iu',
        '/\b\d[\d\s]*\+?\s+[^|]{0,60}?\b(?:offres?|jobs?|positions?)\b/iu',
    ];

    /**
     * Adresses de profils de freelances, d'annuaires de profils et de portfolios : une personne qui se présente
     * n'est pas une offre (Malt, Codeur.com, LesBonsFreelances, Upwork, Fiverr…).
     */
    public const array PROFILE_URL_PATTERNS = [
        '~^https?://[^/]*malt\.[a-z]+/(?:profile|profil)/~i',
        '~^https?://[^/]*malt\.[a-z]+/a/freelance~i',
        '~^https?://[^/]*codeur\.com/-[^/]+~i',
        '~^https?://[^/]*codeur\.com/(?:users|freelances?)/~i',
        '~^https?://[^/]*lesbonsfreelances\.com/freelances/~i',
        '~^https?://[^/]*(?:upwork|freelancer|fiverr|comeup|5euros)\.[a-z.]+/(?:freelancers?|u|users?|profiles?|categories)/~i',
        '~^https?://[^/]+/(?:portfolio|profil|profile|about(?:-me)?|a-propos|cv)(?:/|$)~i',
        '~^https?://[^/]*portfolio[^/]*/~i',
    ];

    /**
     * Titres de présentation personnelle : « Prénom Nom, Développeur PHP », « Prénom Nom — Freelance », « Portfolio ».
     * Le nom propre est exclu du drapeau `i` : selon la version de PCRE2, la casse ignorée laisse \p{Ll} accepter des majuscules
     * et « Mistral AI, Développeur PHP » passerait pour un profil.
     */
    public const array PROFILE_TITLE_PATTERNS = [
        '/\bportfolio\b/iu',
        '/^(?-i:\p{Lu}\p{Ll}+(?:[ -]\p{Lu}\p{Ll}*\.?){1,2})\s*(?:[,—–|:·]| - )\s*(?:lead |senior |full[- ]?stack |expert )?(?:d[ée]veloppeu|developer|dev\b|freelance|expert|architecte|ingénieur|consultant|intégrateur|webmaster)/iu',
        '/^(?-i:\p{Lu}\p{Ll}+(?:[ -]\p{Lu}\p{Ll}*\.?){1,2})\s*(?:\([^)]*\)\s*)?·\s*(?:cv|curriculum)\b/iu',
        '/\b(?:for hire|à votre service)\b|\[hire me\]|\bhire (?:a|an|the|top|remote)\b|\bannuaire\b/iu',
        '/^[^,|]{2,25},\s*(?:d[ée]veloppeu|developer|dev\b)[^,|]{0,60}-\s*(?:codeur\.com|malt)\s*$/iu',
        '/\b\d[\d\s]*\+?\s+(?:profils?|freelances?)\b/iu',
        '/\b(?:profils?|freelances?) disponibles?\b/iu',
    ];

    /** Phrases à la première personne d'un profil ou d'un portfolio (jamais d'une entreprise qui recrute). */
    public const array PROFILE_TEXT_PATTERNS = [
        '/\b(?:je suis|i am|i\'m)\s+(?:un |une |a |an )?(?:développeu|developer|freelance|consultant|ingénieur|full)/iu',
        '/\b(?:contactez-moi|hire me|mon portfolio|my portfolio|mes réalisations|my work)\b/iu',
    ];

    public const array DEFAULT_JOB_SIGNALS = [
        'job',
        'jobs',
        'emploi',
        'emplois',
        'recrute',
        'hiring',
        'remote',
        'freelance',
        'mission',
        'cdi',
        'developer',
        'développeur',
        'backend',
        'full stack',
        'fullstack',
    ];

    /**
     * @param list<string> $blockedPatterns
     * @param list<string> $jobSignals
     */
    public function __construct(
        private array $blockedPatterns = self::DEFAULT_BLOCKED_PATTERNS,
        private array $jobSignals = self::DEFAULT_JOB_SIGNALS,
    ) {
    }

    public function isClearlyIrrelevant(string $title, string $url, string $description): bool
    {
        foreach (self::LISTING_TITLE_PATTERNS as $pattern) {
            if (preg_match($pattern, $title) === 1) {
                return true;
            }
        }

        if (self::isHomepage($url) || self::isFreelancePromotion($title, $url)) {
            return true;
        }

        foreach (self::PROFILE_URL_PATTERNS as $pattern) {
            if (preg_match($pattern, $url) === 1) {
                return true;
            }
        }

        foreach (self::PROFILE_TITLE_PATTERNS as $pattern) {
            if (preg_match($pattern, $title) === 1) {
                return true;
            }
        }

        foreach (self::PROFILE_TEXT_PATTERNS as $pattern) {
            if (preg_match($pattern, $description) === 1) {
                return true;
            }
        }

        $text = strtolower($title . ' ' . $url . ' ' . $description);

        foreach ($this->blockedPatterns as $pattern) {
            if ($pattern !== '' && str_contains($text, $pattern)) {
                return true;
            }
        }

        return array_all(
            $this->jobSignals,
            static fn (string $signal): bool => $signal === '' || !str_contains($text, $signal),
        );
    }

    /**
     * Une offre vit sur une page précise ; la racine d'un domaine (ou sa racine de langue) est la page d'accueil d'un site,
     * le plus souvent le portfolio d'un freelance ou d'une agence.
     */
    private static function isHomepage(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['host']) || isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }

        return preg_match('~^/?(?:(?:fr|en)(?:-[a-z]{2})?/?)?$~i', $parts['path'] ?? '') === 1;
    }

    /**
     * « Développeur WordPress freelance à Marseille » est une page de présentation ; « Mission freelance PHP » ou
     * « Développeur PHP Senior Freelance (H/F) » est une offre. Une adresse qui parle d'emploi ou de mission protège aussi.
     */
    private static function isFreelancePromotion(string $title, string $url): bool
    {
        if (preg_match('/\bfreelance\b/iu', $title) !== 1) {
            return false;
        }

        $offerInTitle = preg_match('~mission|h/f|f/h|recrut|recherch|offre|\bcdi\b|\bcdd\b|\bposte\b|\bwanted\b|\bhiring\b~iu', $title) === 1;
        $offerInUrl = preg_match('~/(?:jobs?|offres?|emplois?|missions?|recrut|careers?|carri[eè]res?|candidat|apply|annonces?)[-/_]?~i', (string) parse_url($url, PHP_URL_PATH)) === 1;

        return !$offerInTitle && !$offerInUrl;
    }
}
