<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Company;
use Doctrine\ORM\QueryBuilder;
use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/** @extends ServiceEntityRepository<Company> */
final class CompanyRepository extends ServiceEntityRepository
{
    public const string UNKNOWN_EMPLOYEES = 'unknown';

    /** Effectif minimal demandé → première tranche INSEE qui le garantit. */
    public const array MINIMUM_RANGES = [3 => '02', 10 => '11', 50 => '21', 250 => '32'];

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
     * @param array{q?: ?string, commune?: ?string, naf?: ?string, nature?: ?string, status?: ?string, employees?: ?string} $filters
     * @param array{key: string, max: ?int}|null $travel départ courant et durée maximale
     *
     * @return array{items: list<Company>, total: int, page: int}
     */
    public function search(array $filters, string $sort, int $page, int $perPage, ?array $travel = null): array
    {
        $total = (int) $this->filtered($filters, $travel)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
        // Une page au-delà de la dernière est ramenée à la dernière.
        $page = min($page, max(1, (int) ceil($total / $perPage)));

        $query = $this->filtered($filters, $travel);
        if ($sort === 'distance' && $travel !== null) {
            // Trajet inconnu (ou calculé depuis un autre départ) : après les autres, jamais compté comme proche.
            $query->addSelect('CASE WHEN c.travelOrigin = :origin AND c.travelMinutes IS NOT NULL THEN 0 ELSE 1 END AS HIDDEN unmeasured')
                ->addSelect('CASE WHEN c.travelOrigin = :origin THEN c.travelMinutes ELSE 0 END AS HIDDEN minutes')
                ->setParameter('origin', $travel['key'])
                ->orderBy('unmeasured', 'ASC')->addOrderBy('minutes', 'ASC')->addOrderBy('c.name', 'ASC');
        } elseif ($sort === 'recent') {
            $query->orderBy('c.createdAt', 'DESC');
        } elseif ($sort === 'score') {
            // Les entreprises non évaluées viennent après, sans être traitées comme des scores nuls.
            $query->addSelect('CASE WHEN c.qualificationScore IS NULL THEN 1 ELSE 0 END AS HIDDEN unscored')
                ->orderBy('unscored', 'ASC')->addOrderBy('c.qualificationScore', 'DESC')->addOrderBy('c.name', 'ASC');
        } else {
            $query->orderBy('c.name', 'ASC');
        }

        /** @var list<Company> $items */
        $items = $query->addOrderBy('c.id', 'ASC')->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getResult();

        return ['items' => $items, 'total' => $total, 'page' => $page];
    }

    /** @return list<int> entreprises dans le périmètre dont le trajet reste à chercher depuis ce départ */
    public function idsWithoutTravel(string $originKey, bool $retry): array
    {
        $query = $this->createQueryBuilder('c')->select('c.id')
            ->where('c.status != :out')->setParameter('out', CompanyStatus::OutOfScope)
            ->andWhere('c.travelOrigin IS NULL OR c.travelOrigin != :origin' . ($retry ? ' OR c.travelMinutes IS NULL' : ''))
            ->setParameter('origin', $originKey)->orderBy('c.id', 'ASC');

        return array_map(intval(...), $query->getQuery()->getSingleColumnResult());
    }

    /**
     * Entreprises au site enregistré, dans le périmètre, à qualifier : d'abord celles qui suivent `$afterId`, puis le
     * début de la liste.
     *
     * @return list<int>
     */
    public function idsToQualify(bool $onlyUnqualified, int $limit, int $afterId = 0): array
    {
        $query = $this->createQueryBuilder('c')->select('c.id')
            ->addSelect('CASE WHEN c.id > :after THEN 0 ELSE 1 END AS HIDDEN wrapped')
            ->where('c.website IS NOT NULL AND c.status != :out')
            ->setParameter('out', CompanyStatus::OutOfScope)->setParameter('after', $afterId)
            ->orderBy('wrapped', 'ASC')->addOrderBy('c.id', 'ASC')->setMaxResults($limit);
        if ($onlyUnqualified) {
            $query->andWhere('c.qualificationScore IS NULL');
        }

        return array_map(intval(...), $query->getQuery()->getSingleColumnResult());
    }

    /** Structures trop petites, jamais touchées par vous : marquées hors périmètre, jamais supprimées. */
    public function markTooSmall(bool $dryRun, \DateTimeImmutable $now): int
    {
        $where = "c.status = :open AND c.notes IS NULL AND c.website IS NULL
            AND ((c.nature = :company AND c.employeeRange IN ('00', '01', '02')) OR (c.nature = :association AND c.employeeRange = '00'))
            AND NOT EXISTS (SELECT ct.id FROM App\\Entity\\CompanyContact ct WHERE ct.company = c)
            AND NOT EXISTS (SELECT o.id FROM App\\Entity\\Outreach o WHERE o.company = c)";
        $parameters = ['open' => CompanyStatus::ToContact, 'company' => CompanyNature::Company, 'association' => CompanyNature::Association];

        $dql = $dryRun
            ? 'SELECT COUNT(c.id) FROM App\\Entity\\Company c WHERE ' . $where
            : 'UPDATE App\\Entity\\Company c SET c.status = :out, c.updatedAt = :now WHERE ' . $where;
        $query = $this->getEntityManager()->createQuery($dql);
        foreach ($parameters as $name => $value) {
            $query->setParameter($name, $value);
        }

        if ($dryRun) {
            return (int) $query->getSingleScalarResult();
        }

        return (int) $query->setParameter('out', CompanyStatus::OutOfScope)->setParameter('now', $now)->execute();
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

    /**
     * @param array{q?: ?string, commune?: ?string, naf?: ?string, nature?: ?string, status?: ?string, employees?: ?string} $filters
     * @param array{key: string, max: ?int}|null $travel
     */
    private function filtered(array $filters, ?array $travel = null): QueryBuilder
    {
        $query = $this->createQueryBuilder('c');

        if (($travel['max'] ?? null) !== null) {
            $query->andWhere('c.travelOrigin = :origin AND c.travelMinutes <= :max')->setParameter('origin', $travel['key'])->setParameter('max', $travel['max']);
        }

        if (($filters['q'] ?? null) !== null) {
            $query->andWhere("LOWER(c.name) LIKE :q ESCAPE '!'")
                ->setParameter('q', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($filters['q'])) . '%');
        }

        foreach (['commune' => 'commune', 'naf' => 'nafCode', 'nature' => 'nature', 'status' => 'status'] as $filter => $field) {
            if (($filters[$filter] ?? null) !== null) {
                $query->andWhere(sprintf('c.%s = :%s', $field, $filter))->setParameter($filter, $filters[$filter]);
            }
        }

        $employees = $filters['employees'] ?? null;
        if ($employees === self::UNKNOWN_EMPLOYEES) {
            $query->andWhere('c.employeeRange IS NULL');
        } elseif ($employees !== null) {
            // Les codes de tranche INSEE se comparent dans l'ordre. Un effectif inconnu ne satisfait aucun minimum.
            $query->andWhere('c.employeeRange >= :range')->setParameter('range', self::MINIMUM_RANGES[(int) $employees]);
        }

        return $query;
    }
}
