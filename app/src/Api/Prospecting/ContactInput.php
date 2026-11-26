<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Api\Shared\SafeUrl;
use App\Prospecting\Contact\ContactData;
use App\Api\Shared\InvalidInputException;

/** Corps d'un contact : mise à jour partielle sur `$current`, valeurs vérifiées, jamais tronquées. */
final class ContactInput
{
    private const array LIMITS = ['first_name' => 100, 'last_name' => 100, 'role' => 150, 'email' => 180, 'linkedin_url' => 255];

    /**
     * @param array<string, mixed> $body
     *
     * @throws InvalidInputException
     */
    public static function read(array $body, ContactData $current = new ContactData()): ContactData
    {
        $errors = [];
        foreach (array_diff(array_keys($body), array_keys(self::LIMITS)) as $unknown) {
            $errors[(string) $unknown] = 'Champ inconnu.';
        }

        $values = [
            'first_name' => $current->firstName,
            'last_name' => $current->lastName,
            'role' => $current->role,
            'email' => $current->email,
            'linkedin_url' => $current->linkedinUrl,
        ];

        foreach (self::LIMITS as $field => $max) {
            if (!\array_key_exists($field, $body)) {
                continue;
            }

            $value = $body[$field];
            if ($value !== null && !\is_string($value)) {
                $errors[$field] = 'Texte attendu.';
            } elseif (\is_string($value) && mb_strlen(trim($value)) > $max) {
                $errors[$field] = sprintf('%d caractères au maximum.', $max);
            } else {
                $values[$field] = $value === null || trim($value) === '' ? null : trim($value);
            }
        }

        if ($values['email'] !== null && !isset($errors['email']) && filter_var($values['email'], FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false) {
            $errors['email'] = 'Adresse email mal formée.';
        }

        if ($values['linkedin_url'] !== null && !isset($errors['linkedin_url']) && SafeUrl::http($values['linkedin_url']) === null) {
            $errors['linkedin_url'] = 'Adresse http(s) attendue.';
        }

        if ($errors === [] && $values['last_name'] === null && $values['email'] === null) {
            $errors['last_name'] = 'Indiquez au moins un nom ou une adresse email.';
        }

        if ($errors !== []) {
            throw new InvalidInputException($errors);
        }

        return new ContactData($values['first_name'], $values['last_name'], $values['role'], $values['email'], $values['linkedin_url']);
    }
}
