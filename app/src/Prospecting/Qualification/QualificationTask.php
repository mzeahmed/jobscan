<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

use Psr\Log\LoggerInterface;
use App\Prospecting\CompanyStatus;
use App\Prospecting\TaskInterface;
use App\Prospecting\ProgressReporter;
use App\Repository\CompanyRepository;
use App\Prospecting\TaskFailedException;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ProspectingRunRepository;

/**
 * Qualifie les entreprises dont vous avez enregistré le site, par petits lots. `only_unqualified` (défaut : vrai) ne
 * retraite pas les succès. Chaque exécution reprend après la dernière entreprise traitée par la précédente : des sites
 * illisibles en tête de liste ne bloquent pas les suivants.
 */
final readonly class QualificationTask implements TaskInterface
{
    public const string TYPE = 'qualification';
    public const int DEFAULT_LIMIT = 50;
    public const int MAX_LIMIT = 100;

    public function __construct(
        private QualificationService $qualification,
        private CompanyRepository $companies,
        private ProspectingRunRepository $runs,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function run(array $parameters, ProgressReporter $progress): array
    {
        $limit = \is_int($parameters['limit'] ?? null) ? max(1, min(self::MAX_LIMIT, $parameters['limit'])) : self::DEFAULT_LIMIT;
        $onlyUnqualified = ($parameters['only_unqualified'] ?? true) !== false;
        $previous = $this->runs->lastResult(self::TYPE)['last_id'] ?? null;
        $lastId = \is_int($previous) ? $previous : 0;

        $ids = $this->companies->idsToQualify($onlyUnqualified, $limit, $lastId);
        $total = \count($ids);
        $counts = ['evaluated' => 0, 'unreadable' => 0, 'skipped' => 0, 'errors' => 0];
        $progress->report(0, $total);

        foreach ($ids as $done => $id) {
            try {
                $company = $this->companies->find($id);
                $status = $company === null || $company->getStatus() === CompanyStatus::OutOfScope
                    ? QualificationStatus::Outdated
                    : $this->qualification->qualify($company)->status;
                ++$counts[match ($status) {
                    QualificationStatus::Qualified => 'evaluated',
                    QualificationStatus::Unreadable => 'unreadable',
                    QualificationStatus::NoWebsite, QualificationStatus::Outdated => 'skipped',
                }];
            } catch (\Throwable $e) {
                // Le message peut citer une entreprise ou une personne : seule la classe est journalisée.
                ++$counts['errors'];
                $this->logger->warning('Prospection : qualification en échec.', ['company' => $id, 'exception' => $e::class]);
            }

            $this->entityManager->clear();
            $lastId = $id;
            $progress->report($done + 1, $total);
        }

        if ($total > 0 && $counts['errors'] === $total) {
            throw new TaskFailedException('Aucune entreprise n\'a pu être traitée (voir les journaux).');
        }

        return ['targets' => $total, ...$counts, 'last_id' => $lastId];
    }
}
