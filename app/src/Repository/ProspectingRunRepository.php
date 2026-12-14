<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProspectingRun;
use App\Prospecting\RunStatus;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<ProspectingRun> */
final class ProspectingRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProspectingRun::class);
    }

    /** @return array<string, mixed> résumé de la dernière tâche de ce type menée à son terme */
    public function lastResult(string $type): array
    {
        return $this->findOneBy(['type' => $type, 'status' => RunStatus::Done], ['id' => 'DESC'])?->getResult() ?? [];
    }

    /** @return list<ProspectingRun> de la plus récente à la plus ancienne */
    public function latest(int $limit): array
    {
        return $this->findBy([], ['id' => 'DESC'], $limit);
    }
}
