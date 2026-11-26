<?php

declare(strict_types=1);

namespace App\Prospecting;

/** Remis à la tâche en cours pour qu'elle signale son avancement (au moins toutes les quelques minutes). */
final readonly class ProgressReporter
{
    public function __construct(
        private RunQueue $queue,
        private int $runId,
    ) {
    }

    public function report(int $processed, ?int $total = null): void
    {
        $this->queue->progress($this->runId, $processed, $total, new \DateTimeImmutable());
    }
}
