<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

/** Informations d'un contact, déjà nettoyées. `null` : inconnu, jamais deviné. */
final readonly class ContactData
{
    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $role = null,
        public ?string $email = null,
        public ?string $linkedinUrl = null,
    ) {
    }
}
