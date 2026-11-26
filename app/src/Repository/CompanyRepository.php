<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Company;
use Doctrine\ORM\QueryBuilder;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<Company> */
final class CompanyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Company::class);
    }

    /**
     * @param list<string> $sirets
     *
     * @return list<string> ceux qui sont déjà enregistrés
     */
    public function knownSirets(array $sirets): array
    {
        if ($sirets === []) {
            return [];
        }

        /** @var list<string> */
        return $this->createQueryBuilder('c')->select('c.siret')->where('c.siret IN (:sirets)')
            ->setParameter('sirets', $sirets, ArrayParameterType::STRING)->getQuery()->getSingleColumnResult();
    }

    /**
     * @param array{q?: ?string, commune?: ?string, naf?: ?string, nature?: ?string, status?: ?string} $filters
     *
     * @return array{items: list<Company>, total: int, page: int}
     */
    public function search(array $filters, string $sort, int $page, int $perPage): array
    {
        $total = (int) $this->filtered($filters)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
        // Une page au-delà de la dernière est ramenée à la dernière.
        $page = min($page, max(1, (int) ceil($total / $perPage)));

        $query = $this->filtered($filters);
        if ($sort === 'recent') {
            $query->orderBy('c.createdAt', 'DESC');
        } else {
            $query->orderBy('c.name', 'ASC');
        }

        /** @var list<Company> $items */
        $items = $query->addOrderBy('c.id', 'ASC')->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getResult();

        return ['items' => $items, 'total' => $total, 'page' => $page];
    }

    /** @return list<Company> entreprises dont les notes citent ce texte */
    public function withNotesContaining(string $text): array
    {
        /** @var list<Company> */
        return $this->createQueryBuilder('c')->where("LOWER(c.notes) LIKE :text ESCAPE '!'")
            ->setParameter('text', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($text)) . '%')
            ->getQuery()->getResult();
    }

    /** @return list<string> valeurs présentes d'une colonne filtrable, pour les listes de choix */
    public function distinct(string $field): array
    {
        \assert(in_array($field, ['commune', 'nafCode'], true));

        /** @var list<string> */
        return $this->createQueryBuilder('c')->select('DISTINCT c.' . $field)->where(sprintf('c.%s IS NOT NULL', $field))
            ->orderBy('c.' . $field, 'ASC')->getQuery()->getSingleColumnResult();
    }

    /** @param array{q?: ?string, commune?: ?string, naf?: ?string, nature?: ?string, status?: ?string} $filters */
    private function filtered(array $filters): QueryBuilder
    {
        $query = $this->createQueryBuilder('c');

        if (($filters['q'] ?? null) !== null) {
            $query->andWhere("LOWER(c.name) LIKE :q ESCAPE '!'")
                ->setParameter('q', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['q'])) . '%');
        }

        foreach (['commune' => 'commune', 'naf' => 'nafCode', 'nature' => 'nature', 'status' => 'status'] as $filter => $field) {
            if (($filters[$filter] ?? null) !== null) {
                $query->andWhere(sprintf('c.%s = :%s', $field, $filter))->setParameter($filter, $filters[$filter]);
            }
        }

        return $query;
    }
}
