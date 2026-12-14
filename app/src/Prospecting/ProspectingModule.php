<?php

declare(strict_types=1);

namespace App\Prospecting;

use App\Entity\ProspectingRun;
use App\Prospecting\Sirene\SireneClient;
use App\Repository\ProspectingRunRepository;

/** État du module et lancement d'un scan, pour l'API et la ligne de commande. */
final readonly class ProspectingModule
{
    public function __construct(
        private bool $enabled,
        private SireneClient $sirene,
        private RunQueue $queue,
        private ProspectingRunRepository $runs,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function hasSireneKey(): bool
    {
        return $this->sirene->isConfigured();
    }

    /** @return ProspectingRun|null null : un scan est déjà en attente ou en cours */
    public function startScan(): ?ProspectingRun
    {
        return $this->start(ScanTask::TYPE);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return ProspectingRun|null null : une tâche de ce type est déjà en attente ou en cours
     */
    public function start(string $type, array $parameters = []): ?ProspectingRun
    {
        $id = $this->queue->enqueueIfIdle($type, $parameters);

        return $id === null ? null : $this->runs->find($id);
    }
}
