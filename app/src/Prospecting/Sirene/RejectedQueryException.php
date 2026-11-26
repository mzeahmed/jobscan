<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

/** Sirene a refusé la requête (400) : trop longue, ou une commune pose problème. */
final class RejectedQueryException extends SireneException
{
}
