<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Outreach;
use App\Entity\OutreachStatusChange;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<OutreachStatusChange> */
final class OutreachStatusChangeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OutreachStatusChange::class);
    }

    /** @return list<OutreachStatusChange> dans l'ordre où ils ont été consignés */
    public function history(Outreach $outreach): array
    {
        return $this->findBy(['outreach' => $outreach], ['id' => 'ASC']);
    }
}
