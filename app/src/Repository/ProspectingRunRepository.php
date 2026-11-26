<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ProspectingRun;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<ProspectingRun> */
final class ProspectingRunRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProspectingRun::class);
    }
}
