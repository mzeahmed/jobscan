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

    public function hasActive(string $type): bool
    {
        return $this->count(['type' => $type, 'status' => [RunStatus::Queued, RunStatus::Running]]) > 0;
    }

    /** @return list<ProspectingRun> de la plus récente à la plus ancienne */
    public function latest(int $limit): array
    {
        return $this->findBy([], ['id' => 'DESC'], $limit);
    }
}
