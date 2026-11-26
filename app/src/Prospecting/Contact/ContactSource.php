<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

enum ContactSource: string
{
    case Manual = 'manual';
    case BusinessRegistry = 'recherche_entreprises';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Saisi par vous',
            self::BusinessRegistry => 'Recherche d\'Entreprises',
        };
    }
}
