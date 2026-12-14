<?php

declare(strict_types=1);

namespace App\Prospecting\Qualification;

use App\Entity\Company;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use App\Profile\ProfileRegistry;
use App\Profile\InvalidProfileException;
use Doctrine\ORM\EntityManagerInterface;

/** Qualifie une entreprise d'après son site : même règle pour la fiche et pour la tâche en lot. Aucun LLM. */
final readonly class QualificationService
{
    /** @param list<string> $knownStack */
    public function __construct(
        private WebsiteInspector $inspector,
        private QualificationScorer $scorer,
        private ProfileRegistry $profiles,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private array $knownStack = [],
    ) {
    }

    /** La lecture du site se fait hors transaction ; l'écriture est une seule requête, liée au site effectivement lu. */
    public function qualify(Company $company): QualificationAttempt
    {
        $website = $company->getWebsite();
        if ($website === null) {
            return new QualificationAttempt(QualificationStatus::NoWebsite);
        }

        $pages = $this->inspector->pages($website);
        if ($pages === []) {
            return new QualificationAttempt(QualificationStatus::Unreadable);
        }

        $result = $this->scorer->score($pages, $this->skills(), $company->getEmployeeRange());
        $updated = $this->connection->executeStatement(
            'UPDATE company SET qualification_score = :score, qualification_details = :details, qualified_at = :now WHERE id = :id AND website = :website',
            [
                'score' => $result->score,
                'details' => ['signals' => $result->signals, 'unknown' => $result->unknown, 'pages' => $result->pages],
                'now' => new \DateTimeImmutable(),
                'id' => $company->getId(),
                'website' => $website,
            ],
            ['details' => Types::JSON, 'now' => Types::DATETIME_IMMUTABLE],
        );
        if ((int) $updated === 0) {
            return new QualificationAttempt(QualificationStatus::Outdated);
        }

        $this->entityManager->refresh($company);

        return new QualificationAttempt(QualificationStatus::Qualified, $result);
    }

    /** @return list<string> vos technologies (profil candidat), à défaut la pile connue */
    private function skills(): array
    {
        try {
            $skills = array_map(static fn ($skill): string => $skill->name, $this->profiles->candidate()->skills ?? []);
        } catch (InvalidProfileException) {
            $skills = [];
        }

        return $skills ?: $this->knownStack;
    }
}
