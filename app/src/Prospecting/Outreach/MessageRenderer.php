<?php

declare(strict_types=1);

namespace App\Prospecting\Outreach;

/** Remplace les variables des modèles de `prospecting.yaml`. Rien n'est deviné : une information absente reste vide. */
final class MessageRenderer
{
    public const string NAME_PLACEHOLDER = '[Votre nom]';

    public function subject(string $template, ?string $firstName, string $company, string $role, ?string $hook, ?string $myName): string
    {
        $line = $this->substitute($template, $firstName, $company, $role, $hook, $myName);

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $line) ?? $line), 0, 255);
    }

    public function body(string $template, ?string $firstName, string $company, string $role, ?string $hook, ?string $myName): string
    {
        $text = $this->substitute($template, $firstName, $company, $role, $hook, $myName);

        // Les lignes laissées vides par une accroche absente sont resserrées.
        return trim(preg_replace('/\n{3,}/', "\n\n", str_replace("\r\n", "\n", $text)) ?? $text) . "\n";
    }

    private function substitute(string $template, ?string $firstName, string $company, string $role, ?string $hook, ?string $myName): string
    {
        // Un seul passage : une valeur contenant « {mon_nom} » n'est pas substituée à son tour.
        return strtr($template, [
            // Aucun genre n'est connu ni deviné.
            '{salutation}' => $firstName === null ? 'Madame, Monsieur' : 'Bonjour ' . $firstName,
            '{denomination}' => $company,
            '{poste}' => $role,
            '{accroche}' => trim((string) $hook),
            '{mon_nom}' => $myName ?? self::NAME_PLACEHOLDER,
        ]);
    }
}
