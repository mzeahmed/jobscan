<?php

declare(strict_types=1);

namespace App\Prospecting;

use Psr\Log\LoggerInterface;
use App\Repository\ProspectingRunRepository;

/** Exécute au plus une tâche en attente. */
final class RunWorker
{
    /** Au-delà, une tâche « en cours » sans signe de vie est considérée comme interrompue. */
    private const string STALE_AFTER = '-15 minutes';

    /** @var array<string, TaskInterface> */
    private array $tasks = [];

    /** @param iterable<TaskInterface> $tasks */
    public function __construct(
        iterable $tasks,
        private readonly RunQueue $queue,
        private readonly ProspectingRunRepository $runs,
        private readonly LoggerInterface $logger,
    ) {
        foreach ($tasks as $task) {
            $this->tasks[$task->type()] = $task;
        }
    }

    /** @return array{id: int, type: string, status: RunStatus, error: ?string}|null null : rien à faire */
    public function runNext(\DateTimeImmutable $now = new \DateTimeImmutable()): ?array
    {
        $stale = $this->queue->failStale($now->modify(self::STALE_AFTER), $now);
        if ($stale > 0) {
            $this->logger->warning('Prospection : tâche(s) interrompue(s) déclarée(s) en échec.', ['count' => $stale]);
        }

        $id = $this->queue->claimNext($now);
        if ($id === null) {
            return null;
        }

        $run = $this->runs->find($id);
        \assert($run !== null);
        $type = $run->getType();
        $parameters = $run->getParameters();
        $error = null;

        try {
            $task = $this->tasks[$type] ?? throw new TaskFailedException(sprintf('Type de tâche inconnu : « %s ».', $type));
            $result = $task->run($parameters, new ProgressReporter($this->queue, $id));
            $this->queue->complete($id, $result, new \DateTimeImmutable());
        } catch (TaskFailedException $e) {
            $error = $e->getMessage();
        } catch (\Throwable $e) {
            // Le message d'une erreur imprévue peut contenir un secret ou une donnée personnelle : ni enregistré, ni journalisé.
            $error = 'Erreur inattendue (voir les journaux).';
            $this->logger->error('Prospection : tâche en échec.', ['run' => $id, 'type' => $type, 'exception' => $e::class, 'file' => $e->getFile(), 'line' => $e->getLine()]);
        }

        if ($error !== null) {
            $this->queue->fail($id, $error, new \DateTimeImmutable());
        }

        return ['id' => $id, 'type' => $type, 'status' => $error === null ? RunStatus::Done : RunStatus::Failed, 'error' => $error];
    }
}
