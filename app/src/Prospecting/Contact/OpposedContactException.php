<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

/** Le message est montré à l'utilisateur. */
final class OpposedContactException extends \RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct('Cette personne s\'est opposée à toute sollicitation : elle ne peut pas être enregistrée.');
    }
}
