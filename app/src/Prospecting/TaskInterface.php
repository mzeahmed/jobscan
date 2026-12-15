<?php

declare(strict_types=1);

namespace App\Prospecting;

/** Un type de tâche longue. Les implémentations sont étiquetées `app.prospecting_task` automatiquement. */
interface TaskInterface
{
    public function type(): string;

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed> résumé enregistré avec la tâche
     *
     * @throws TaskFailedException échec dont le message peut être montré à l'utilisateur
     */
    public function run(array $parameters, ProgressReporter $progress): array;
}
