<?php

declare(strict_types=1);

namespace App\Prospecting;

/** Le message est affiché à l'utilisateur : il ne doit contenir ni secret, ni URL signée, ni donnée personnelle. */
final class TaskFailedException extends \RuntimeException
{
}
