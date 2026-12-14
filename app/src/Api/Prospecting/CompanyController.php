<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Entity\Company;
use App\Api\Shared\SafeUrl;
use App\Api\Shared\JsonBody;
use App\Prospecting\CompanyStatus;
use App\Repository\CompanyRepository;
use App\Repository\OutreachRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Api\Shared\InvalidInputException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * `GET` et `PATCH /api/v1/prospecting/companies/{id}`. La mise à jour est partielle et ne porte que sur ce que vous
 * saisissez (statut, site, notes) : les données Sirene ne se modifient pas.
 */
final class CompanyController extends AbstractProspectingController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly EntityManagerInterface $entityManager,
        private readonly Presenter $presenter,
        private readonly OutreachRepository $outreaches,
    ) {
    }

    #[Route(
        '/prospecting/companies/{id}',
        name: 'api_prospecting_company',
        requirements: ['id' => '\d{1,18}'],
        methods: ['GET']
    )]
    public function show(int $id): JsonResponse
    {
        $this->requireModule();
        $company = $this->companies->find($id);

        return $company === null ? $this->unknown() : $this->company($company);
    }

    #[Route(
        '/prospecting/companies/{id}',
        name: 'api_prospecting_company_update',
        requirements: ['id' => '\d{1,18}'],
        methods: ['PATCH']
    )]
    public function update(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $company = $this->companies->find($id);
        if ($company === null) {
            return $this->unknown();
        }

        $body = JsonBody::read($request);
        $errors = [];
        foreach (array_diff(array_keys($body), ['status', 'website', 'notes']) as $unknown) {
            $errors[(string) $unknown] = 'Champ inconnu.';
        }

        $status = $company->getStatus();
        if (\array_key_exists('status', $body)) {
            $status = \is_string($body['status']) ? CompanyStatus::tryFrom($body['status']) : null;
            if ($status === null) {
                $errors['status'] = 'Statut inconnu.';
            }
        }

        $website = $company->getWebsite();
        if (\array_key_exists('website', $body)) {
            $value = $body['website'];
            if ($value === null || $value === '') {
                $website = null;
            } elseif (!\is_string($value) || mb_strlen($value) > 255 || ($website = SafeUrl::http($value)) === null || parse_url($website, PHP_URL_USER) !== null || parse_url($website, PHP_URL_PASS) !== null) {
                $errors['website'] = 'Adresse http(s) sans identifiants attendue, 255 caractères au maximum.';
            }
        }

        $notes = $company->getNotes();
        if (\array_key_exists('notes', $body)) {
            $value = $body['notes'];
            if ($value !== null && (!\is_string($value) || mb_strlen($value) > 20000)) {
                $errors['notes'] = '20000 caractères au maximum.';
            } else {
                $notes = $value === null || trim($value) === '' ? null : $value;
            }
        }

        if ($errors !== [] || $status === null) {
            return $this->invalidInput(new InvalidInputException($errors));
        }

        $company->annotate($status, $website, $notes, new \DateTimeImmutable());
        $this->entityManager->flush();

        return $this->company($company, 'Fiche enregistrée.');
    }

    private function company(Company $company, ?string $message = null): JsonResponse
    {
        return $this->success(
            ['company' => [...Presenter::detail($company, $this->presenter->originKey()), 'contacts' => $this->presenter->contacts($company), 'outreach' => array_map($this->presenter->outreachSummary(...), $this->outreaches->ofCompany($company))], ...($message === null ? [] : ['message' => $message])],
            headers: ['Cache-Control' => 'no-store'],
        );
    }

    private function unknown(): JsonResponse
    {
        return $this->error(['message' => 'Entreprise introuvable.'], JsonResponse::HTTP_NOT_FOUND);
    }
}
