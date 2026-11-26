<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Company;
use App\Entity\Outreach;
use App\Entity\CompanyContact;
use App\Tracking\ApplicationStatus;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<Outreach> */
final class OutreachRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Outreach::class);
    }

    /** @return list<Outreach> */
    public function ofCompany(Company $company): array
    {
        return $this->findBy(['company' => $company], ['id' => 'DESC']);
    }

    /** @return list<Outreach> */
    public function toContact(CompanyContact $contact): array
    {
        return $this->findBy(['contact' => $contact], ['id' => 'ASC']);
    }

    /** @return list<Outreach> les plus récemment modifiées d'abord */
    public function latest(int $limit): array
    {
        return $this->findBy([], ['updatedAt' => 'DESC', 'id' => 'DESC'], $limit);
    }

    public function hasDraft(Company $company, ?CompanyContact $contact): bool
    {
        return $this->count(['company' => $company, 'contact' => $contact, 'status' => ApplicationStatus::Draft->value]) > 0;
    }
}
