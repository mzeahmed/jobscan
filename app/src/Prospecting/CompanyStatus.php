<?php

declare(strict_types=1);

namespace App\Prospecting;

/** Où vous en êtes avec une entreprise. Le suivi d'une démarche aura ses propres statuts. */
enum CompanyStatus: string
{
    case ToContact = 'to_contact';
    case Ready = 'ready';
    case OutOfScope = 'out_of_scope';

    public function label(): string
    {
        return match ($this) {
            self::ToContact => 'À étudier',
            self::Ready => 'À contacter',
            self::OutOfScope => 'Hors périmètre',
        };
    }
}
