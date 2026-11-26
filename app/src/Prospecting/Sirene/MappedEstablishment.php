<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use App\Prospecting\CompanyNature;

/** Établissement normalisé. `null` : information absente de Sirene, jamais devinée. */
final readonly class MappedEstablishment
{
    public function __construct(
        public string $siret,
        public ?string $siren,
        public string $name,
        public ?string $address,
        public ?string $postalCode,
        public ?string $commune,
        public ?string $employeeRange,
        public ?string $nafCode,
        public ?string $legalCategory,
        public CompanyNature $nature,
        public bool $headquarters,
        public ?\DateTimeImmutable $foundedAt,
    ) {
    }
}
