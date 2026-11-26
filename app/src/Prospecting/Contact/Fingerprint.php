<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

/**
 * Empreintes servant à reconnaître une opposition sans conserver la donnée. Sans sel secret, pour rester valables si les
 * secrets de l'application changent : qui possède la base peut vérifier si une adresse précise y figure.
 */
final class Fingerprint
{
    /** La casse et le suffixe `+étiquette` ne désignent pas une autre boîte. */
    public static function email(string $email): string
    {
        $email = mb_strtolower(trim($email));
        $email = preg_replace('/\+[^@]*(?=@)/', '', $email) ?? $email;

        return hash('sha256', 'email:' . $email);
    }

    public static function person(string $siren, string $firstName, string $lastName): string
    {
        $name = preg_replace('/[\s\-]+/u', ' ', mb_strtolower(trim($firstName . ' ' . $lastName))) ?? '';

        return hash('sha256', 'person:' . $siren . '|' . $name);
    }

    public static function establishment(string $siret): string
    {
        return hash('sha256', 'siret:' . $siret);
    }
}
