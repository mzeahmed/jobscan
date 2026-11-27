<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Profile\ProfileRegistry;
use App\Repository\CompanyRepository;
use App\Repository\OutreachRepository;
use App\Profile\InvalidProfileException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\Qualification\WebsiteInspector;
use App\Prospecting\Qualification\QualificationScorer;

/** `POST …/companies/{id}/qualification` : lit quelques pages du site saisi et calcule un score explicable. */
final class QualificationController extends AbstractProspectingController
{
    /** @param list<string> $knownStack */
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly WebsiteInspector $inspector,
        private readonly QualificationScorer $scorer,
        private readonly ProfileRegistry $profiles,
        private readonly EntityManagerInterface $entityManager,
        private readonly Presenter $presenter,
        private readonly OutreachRepository $outreaches,
        private readonly array $knownStack = [],
    ) {
    }

    #[Route(
        '/prospecting/companies/{id}/qualification',
        name: 'api_prospecting_qualification',
        requirements: ['id' => '\d{1,18}'],
        methods: ['POST']
    )]
    public function __invoke(int $id): JsonResponse
    {
        $this->requireModule();
        $company = $this->companies->find($id);
        if ($company === null) {
            return $this->error(['message' => 'Entreprise introuvable.'], JsonResponse::HTTP_NOT_FOUND);
        }

        $website = $company->getWebsite();
        if ($website === null) {
            return $this->error(['message' => 'Enregistrez d\'abord le site officiel de l\'entreprise.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $pages = $this->inspector->pages($website);
        if ($pages === []) {
            // Rien n'est noté : un site illisible ne dit rien de l'entreprise.
            return $this->error(['message' => 'Site illisible ou refusé (adresse privée, domaine exclu, page non HTML) : aucun score.'], JsonResponse::HTTP_BAD_GATEWAY);
        }

        try {
            $skills = array_map(static fn ($skill): string => $skill->name, $this->profiles->candidate()->skills ?? []);
        } catch (InvalidProfileException) {
            $skills = [];
        }

        $result = $this->scorer->score($pages, $skills ?: $this->knownStack, $company->getEmployeeRange());
        $company->qualify($result, new \DateTimeImmutable());
        $this->entityManager->flush();

        return $this->success(['message' => sprintf('%d page(s) lue(s).', $result->pages), 'company' => [...Presenter::detail($company, $this->presenter->originKey()), 'contacts' => $this->presenter->contacts($company), 'outreach' => array_map($this->presenter->outreachSummary(...), $this->outreaches->ofCompany($company))]], headers: ['Cache-Control' => 'no-store']);
    }
}
