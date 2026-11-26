<?php

declare(strict_types=1);

namespace App\Prospecting;

enum CompanyNature: string
{
    case Company = 'company';
    case TownHall = 'town_hall';
    case Association = 'association';

    public function label(): string
    {
        return match ($this) {
            self::Company => 'Entreprise',
            self::TownHall => 'Mairie',
            self::Association => 'Association',
        };
    }
}
