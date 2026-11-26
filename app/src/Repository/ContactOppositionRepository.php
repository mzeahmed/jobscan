<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ContactOpposition;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<ContactOpposition> */
final class ContactOppositionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ContactOpposition::class);
    }

    /**
     * @param list<string> $fingerprints
     *
     * @return list<string> celles qui font l'objet d'une opposition
     */
    public function opposedAmong(array $fingerprints): array
    {
        if ($fingerprints === []) {
            return [];
        }

        /** @var list<string> */
        return $this->createQueryBuilder('o')->select('o.fingerprint')->where('o.fingerprint IN (:f)')
            ->setParameter('f', $fingerprints, ArrayParameterType::STRING)->getQuery()->getSingleColumnResult();
    }
}
