<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use App\Repository\CompanyRepository;
use App\Api\Shared\InvalidInputException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;

/** `GET /api/v1/prospecting/companies` — filtres validés strictement, pagination bornée. */
final class ListCompaniesController extends AbstractProspectingController
{
    private const int PER_PAGE = 25;

    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly Presenter $presenter,
    ) {
    }

    #[Route(
        '/prospecting/companies',
        name: 'api_prospecting_companies',
        methods: ['GET']
    )]
    public function __invoke(Request $request): JsonResponse
    {
        $this->requireModule();

        $errors = [];
        $filters = [];
        $allowed = [
            'nature' => array_column(CompanyNature::cases(), 'value'),
            'status' => array_column(CompanyStatus::cases(), 'value'),
            'employees' => [CompanyRepository::UNKNOWN_EMPLOYEES, ...array_map(strval(...), array_keys(CompanyRepository::MINIMUM_RANGES))],
        ];

        foreach (['q', 'commune', 'naf', 'nature', 'status', 'employees'] as $name) {
            $value = trim((string) $request->query->get($name, ''));
            $filters[$name] = $value === '' ? null : $value;

            if (mb_strlen($value) > 100 || ($value !== '' && isset($allowed[$name]) && !\in_array($value, $allowed[$name], true))) {
                $errors[$name] = 'Valeur invalide.';
            }
        }

        $sort = (string) $request->query->get('sort', 'name');
        if (!\in_array($sort, ['name', 'recent', 'score', 'distance'], true)) {
            $errors['sort'] = 'Valeur attendue : name, recent, score, distance.';
        }

        $page = filter_var($request->query->get('page', '1'), FILTER_VALIDATE_INT);
        if (!\is_int($page) || $page < 1 || $page > 100000) {
            $errors['page'] = 'Entier attendu entre 1 et 100000.';
        }

        $max = (string) $request->query->get('max_minutes', '');
        if (!\in_array($max, ['', '15', '30', '45', '60'], true)) {
            $errors['max_minutes'] = 'Valeur attendue : 15, 30, 45, 60.';
        }

        if ($errors !== []) {
            return $this->invalidInput(new InvalidInputException($errors));
        }

        $origin = $this->presenter->originKey();
        $travel = $origin === null ? null : ['key' => $origin, 'max' => $max === '' ? null : (int) $max];
        $found = $this->companies->search($filters, $sort, (int) $page, self::PER_PAGE, $travel);

        return $this->success([
            'items' => array_map(static fn ($company): array => Presenter::summary($company, $origin), $found['items']),
            'pagination' => ['page' => $found['page'], 'per_page' => self::PER_PAGE, 'total' => $found['total'], 'total_pages' => max(1, (int) ceil($found['total'] / self::PER_PAGE))],
            'communes' => $this->companies->distinct('commune'),
            'naf_codes' => $this->companies->distinct('nafCode'),
        ], headers: ['Cache-Control' => 'no-store']);
    }
}
