<?php

declare(strict_types=1);

namespace App\Email;

/**
 * Forme des liens d'un email, pour corriger un parser sans montrer son contenu : hôte et chemin dont les identifiants et
 * jetons sont masqués. Jamais les paramètres, qui portent souvent un suivi propre au destinataire.
 */
final class LinkShapes
{
    /** @return array<string, int> forme => nombre de liens, les plus fréquentes d'abord */
    public function of(EmailMessage $email): array
    {
        preg_match_all('~https?://[^\s"\'<>()\[\]]+~i', html_entity_decode($email->html . "\n" . $email->text), $matches);

        $shapes = [];
        foreach (array_unique($matches[0]) as $url) {
            $parts = parse_url($url);
            if (!is_array($parts) || !isset($parts['host'])) {
                continue;
            }

            $segments = array_map(
                // Un segment avec des chiffres, long ou encodé peut identifier le destinataire.
                static fn (string $segment): string => preg_match('~\d|%|=|@~', $segment) === 1 || strlen($segment) > 24 ? '{…}' : $segment,
                explode('/', $parts['path'] ?? ''),
            );
            $shape = strtolower($parts['host']) . implode('/', $segments) . (isset($parts['query']) ? '?…' : '');
            $shapes[$shape] = ($shapes[$shape] ?? 0) + 1;
        }

        arsort($shapes);

        return $shapes;
    }
}
