<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Api\Shared\JsonBody;
use App\Repository\CompanyRepository;
use App\Api\Shared\InvalidInputException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use App\Prospecting\WebsiteDiscovery\SearchClient;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\WebsiteDiscovery\CandidateRanker;
use App\Prospecting\WebsiteDiscovery\SearchException;

/**
 * `POST …/companies/{id}/website-candidates` : cherche le site d'une entreprise, à votre demande. Seuls son nom et sa
 * commune partent vers SearXNG. Rien n'est enregistré : vous confirmez un site par le `PATCH` de la fiche.
 */
final class WebsiteCandidatesController extends AbstractProspectingController
{
    private const string LEGAL_FORMS = '/\b(SASU|SAS|SARL|EURL|SA|SCI|SCOP|SNC|SELARL|SELAS|GIE|EARL)\b/u';

    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly SearchClient $search,
        private readonly CandidateRanker $ranker,
    ) {
    }

    #[Route(
        '/prospecting/companies/{id}/website-candidates',
        name: 'api_prospecting_website_candidates',
        requirements: ['id' => '\d{1,18}'],
        methods: ['POST']
    )]
    public function __invoke(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $company = $this->companies->find($id);
        if ($company === null) {
            return $this->error(['message' => 'Entreprise introuvable.'], JsonResponse::HTTP_NOT_FOUND);
        }

        if ($company->isSoleTrader() && ($request->getContent() === '' ? null : (JsonBody::read($request)['confirm_personal_name'] ?? null)) !== true) {
            return $this->invalidInput(new InvalidInputException(['confirm_personal_name' => 'Entrepreneur individuel : confirmez l\'envoi du nom de la personne au moteur de recherche.']));
        }

        $name = trim((string) preg_replace(['/["\s]+/u', self::LEGAL_FORMS], [' ', ''], $company->getName())) ?: $company->getName();
        $query = trim(sprintf('"%s" %s', $name, $company->getCommune()));

        try {
            $results = $this->search->search($query);
        } catch (SearchException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_BAD_GATEWAY);
        }

        return $this->success(['query' => $query, 'candidates' => $this->ranker->rank($company->getName(), $company->getCommune(), $results)], headers: ['Cache-Control' => 'no-store']);
    }
}
