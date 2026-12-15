<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Repository\CompanyRepository;
use App\Repository\OutreachRepository;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\Qualification\QualificationStatus;
use App\Prospecting\Qualification\QualificationService;

/** `POST …/companies/{id}/qualification` : lit quelques pages du site saisi et calcule un score explicable. */
final class QualificationController extends AbstractProspectingController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly QualificationService $qualification,
        private readonly Presenter $presenter,
        private readonly OutreachRepository $outreaches,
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

        $attempt = $this->qualification->qualify($company);
        if ($attempt->result === null) {
            [$message, $status] = match ($attempt->status) {
                QualificationStatus::NoWebsite => ['Enregistrez d\'abord le site officiel de l\'entreprise.', JsonResponse::HTTP_UNPROCESSABLE_ENTITY],
                QualificationStatus::Outdated => ['La fiche a changé pendant l\'analyse : relancez-la.', JsonResponse::HTTP_CONFLICT],
                // Rien n'est noté : un site illisible ne dit rien de l'entreprise.
                default => ['Site illisible ou refusé (adresse privée, domaine exclu, page non HTML) : aucun score.', JsonResponse::HTTP_BAD_GATEWAY],
            };

            return $this->error(['message' => $message], $status);
        }

        return $this->success(['message' => sprintf('%d page(s) lue(s).', $attempt->result->pages), 'company' => [...Presenter::detail($company, $this->presenter->originKey()), 'contacts' => $this->presenter->contacts($company), 'outreach' => array_map($this->presenter->outreachSummary(...), $this->outreaches->ofCompany($company))]], headers: ['Cache-Control' => 'no-store']);
    }
}
