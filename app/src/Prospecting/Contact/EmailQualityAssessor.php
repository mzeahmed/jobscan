<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

/** Apprécie une adresse d'après sa seule forme et le site de l'entreprise. Rien n'est envoyé nulle part pour la vérifier. */
final class EmailQualityAssessor
{
    private const array PERSONAL_DOMAINS = [
        'gmail.com', 'googlemail.com', 'yahoo.fr', 'yahoo.com', 'hotmail.com', 'hotmail.fr', 'outlook.com', 'outlook.fr',
        'live.com', 'live.fr', 'msn.com', 'icloud.com', 'me.com', 'protonmail.com', 'proton.me', 'orange.fr', 'wanadoo.fr',
        'free.fr', 'sfr.fr', 'laposte.net', 'aol.com',
    ];

    private const array GENERIC_NAMES = [
        'contact', 'info', 'hello', 'bonjour', 'admin', 'office', 'accueil', 'support', 'sales', 'commercial',
        'noreply', 'no-reply', 'donotreply',
    ];

    public function assess(string $email, ?string $website = null): EmailQuality
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false) {
            return new EmailQuality('bad', 'adresse mal formée');
        }

        [$name, $domain] = explode('@', mb_strtolower($email), 2);
        $name = explode('+', $name, 2)[0];
        $notes = [];

        if (in_array($name, ['noreply', 'no-reply', 'donotreply'], true)) {
            return new EmailQuality('bad', 'adresse qui ne reçoit pas de réponse');
        }

        $host = $website === null ? null : parse_url(mb_strtolower($website), PHP_URL_HOST);
        $host = is_string($host) ? (preg_replace('/^www\./', '', $host) ?? $host) : null;

        if (in_array($domain, self::PERSONAL_DOMAINS, true)) {
            $notes[] = sprintf('domaine personnel (%s)', $domain);
        } elseif ($host !== null && $domain !== $host && !str_ends_with($domain, '.' . $host)) {
            $notes[] = sprintf('domaine différent du site (%s)', $host);
        }

        if (in_array($name, self::GENERIC_NAMES, true)) {
            $notes[] = sprintf('adresse générique (%s)', $name);
        }

        return $notes === [] ? new EmailQuality('ok') : new EmailQuality('warn', implode(', ', $notes));
    }
}
