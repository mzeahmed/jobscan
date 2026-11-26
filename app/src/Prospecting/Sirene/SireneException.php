<?php

declare(strict_types=1);

namespace App\Prospecting\Sirene;

use App\Prospecting\TaskFailedException;

/** Échec d'une API publique (Sirene, API Géo). Le message est montré à l'écran : jamais de clé ni d'URL. */
class SireneException extends \RuntimeException
{
    public function toTaskFailure(): TaskFailedException
    {
        return new TaskFailedException($this->getMessage(), previous: $this);
    }
}
