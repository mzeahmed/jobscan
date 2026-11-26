<?php

declare(strict_types=1);

namespace App\Prospecting;

/** Tâche sans effet : vérifie que la file et la planification fonctionnent (`app:prospecting:work --ping`). */
final class PingTask implements TaskInterface
{
    public const string TYPE = 'ping';

    public function type(): string
    {
        return self::TYPE;
    }

    public function run(array $parameters, ProgressReporter $progress): array
    {
        $progress->report(1, 1);

        return ['pong' => true];
    }
}
