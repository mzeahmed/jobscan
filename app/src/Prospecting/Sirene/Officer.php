<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

/** Dirigeant publié au registre : une personne physique. */
final readonly class Officer
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $role,
    ) {
    }
}
