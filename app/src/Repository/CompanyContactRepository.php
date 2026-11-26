<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Company;
use App\Entity\CompanyContact;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<CompanyContact> */
final class CompanyContactRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CompanyContact::class);
    }

    /** @return list<CompanyContact> */
    public function ofCompany(Company $company): array
    {
        return $this->findBy(['company' => $company], ['id' => 'ASC']);
    }

    /** @return list<CompanyContact> */
    public function byEmailFingerprint(string $fingerprint): array
    {
        return $this->findBy(['emailFingerprint' => $fingerprint], ['id' => 'ASC']);
    }

    /** @return list<CompanyContact> contacts sans modification depuis `$before` */
    public function untouchedSince(\DateTimeImmutable $before): array
    {
        /** @var list<CompanyContact> */
        return $this->createQueryBuilder('c')->where('c.updatedAt < :before')->setParameter('before', $before)->getQuery()->getResult();
    }
}
