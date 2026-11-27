<?php

declare(strict_types=1);

namespace App\Prospecting\Travel;

/** Service indisponible (à distinguer de « adresse introuvable »). Message affichable : jamais d'adresse ni d'URL. */
final class TravelException extends \RuntimeException
{
}
