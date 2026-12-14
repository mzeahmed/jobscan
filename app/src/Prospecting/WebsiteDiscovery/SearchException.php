<?php

declare(strict_types=1);

namespace App\Prospecting\WebsiteDiscovery;

/** Recherche impossible : le message peut être montré à l'utilisateur et ne cite pas la requête. */
final class SearchException extends \RuntimeException
{
}
