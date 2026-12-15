<?php

declare(strict_types=1);

namespace App\Prospecting;

use Doctrine\DBAL\Connection;
use App\Entity\ProspectingRun;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * File des tâches de prospection. Chaque changement d'état est une seule requête conditionnelle : il reste juste si deux
 * processus s'exécutent en même temps, et si l'EntityManager a été fermé par une erreur de la tâche.
 */
final readonly class RunQueue
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Connection $connection,
    ) {
    }

    /** @param array<string, mixed> $parameters */
    public function enqueue(string $type, array $parameters = [], \DateTimeImmutable $now = new \DateTimeImmutable()): ProspectingRun
    {
        $run = new ProspectingRun($type, $parameters, $now);
        $this->entityManager->persist($run);
        $this->entityManager->flush();

        return $run;
    }

    /**
     * Comme `enqueue`, sauf si une tâche de ce type attend ou s'exécute déjà. La vérification et l'insertion forment une
     * seule requête : deux demandes simultanées ne créent pas deux tâches.
     *
     * @param array<string, mixed> $parameters
     *
     * @return int|null identifiant de la tâche créée
     */
    public function enqueueIfIdle(string $type, array $parameters = [], \DateTimeImmutable $now = new \DateTimeImmutable()): ?int
    {
        $ids = $this->connection->executeQuery(
            <<<'SQL'
                INSERT INTO prospecting_run (status, processed_count, type, parameters, created_at)
                SELECT 'queued', 0, :type, :parameters, :now
                WHERE NOT EXISTS (SELECT 1 FROM prospecting_run WHERE type = :type AND status IN ('queued', 'running'))
                RETURNING id
                SQL,
            ['type' => $type, 'parameters' => $parameters, 'now' => $now],
            ['parameters' => Types::JSON, 'now' => Types::DATETIME_IMMUTABLE],
        )->fetchFirstColumn();

        return $ids === [] ? null : (int) $ids[0];
    }

    /**
     * Prend la plus ancienne tâche en attente, sauf si une autre est déjà en cours : une seule à la fois.
     *
     * @return int|null identifiant de la tâche prise
     */
    public function claimNext(\DateTimeImmutable $now): ?int
    {
        $ids = $this->connection->executeQuery(
            <<<'SQL'
                UPDATE prospecting_run SET status = 'running', started_at = :now, heartbeat_at = :now
                WHERE id = (SELECT id FROM prospecting_run WHERE status = 'queued' ORDER BY id LIMIT 1)
                  AND NOT EXISTS (SELECT 1 FROM prospecting_run WHERE status = 'running')
                RETURNING id
                SQL,
            ['now' => $now],
            ['now' => Types::DATETIME_IMMUTABLE],
        )->fetchFirstColumn();

        return $ids === [] ? null : (int) $ids[0];
    }

    /** Signale que la tâche avance. Sans signe de vie, elle sera déclarée interrompue. */
    public function progress(int $id, int $processed, ?int $total, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            "UPDATE prospecting_run SET processed_count = :processed, total_count = :total, heartbeat_at = :now WHERE id = :id AND status = 'running'",
            ['processed' => $processed, 'total' => $total, 'now' => $now, 'id' => $id],
            ['now' => Types::DATETIME_IMMUTABLE],
        );
    }

    /** @param array<string, mixed> $result */
    public function complete(int $id, array $result, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            "UPDATE prospecting_run SET status = 'done', result = :result, finished_at = :now WHERE id = :id AND status = 'running'",
            ['result' => $result, 'now' => $now, 'id' => $id],
            ['result' => Types::JSON, 'now' => Types::DATETIME_IMMUTABLE],
        );
    }

    public function fail(int $id, string $error, \DateTimeImmutable $now): void
    {
        $this->connection->executeStatement(
            "UPDATE prospecting_run SET status = 'failed', error = :error, finished_at = :now WHERE id = :id AND status = 'running'",
            ['error' => mb_substr($error, 0, 500), 'now' => $now, 'id' => $id],
            ['now' => Types::DATETIME_IMMUTABLE],
        );
    }

    /** Déclare interrompues les tâches « en cours » sans signe de vie depuis `$before` (arrêt brutal). */
    public function failStale(\DateTimeImmutable $before, \DateTimeImmutable $now): int
    {
        return (int) $this->connection->executeStatement(
            "UPDATE prospecting_run SET status = 'failed', error = :error, finished_at = :now WHERE status = 'running' AND heartbeat_at < :before",
            ['error' => 'Tâche interrompue : aucun signe de vie.', 'now' => $now, 'before' => $before],
            ['now' => Types::DATETIME_IMMUTABLE, 'before' => Types::DATETIME_IMMUTABLE],
        );
    }
}
