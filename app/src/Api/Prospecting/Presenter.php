<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Entity\Company;
use App\Api\Shared\SafeUrl;
use App\Entity\ProspectingRun;
use App\Prospecting\CompanyStatus;
use App\Prospecting\Sirene\SireneReference;

/** Les textes Sirene sont publiés tels quels, en texte : le front ne les interprète jamais comme du HTML. */
final class Presenter
{
    /** @return array<string, mixed> */
    public static function summary(Company $company): array
    {
        return [
            'id' => $company->getId(),
            'name' => $company->getName(),
            'siret' => $company->getSiret(),
            'commune' => $company->getCommune(),
            'naf_code' => $company->getNafCode(),
            'naf_label' => SireneReference::DEFAULT_NAF_CODES[$company->getNafCode() ?? ''] ?? null,
            'employee_range' => SireneReference::employeeRangeLabel($company->getEmployeeRange()),
            'nature' => ['value' => $company->getNature()->value, 'label' => $company->getNature()->label()],
            'status' => ['value' => $company->getStatus()->value, 'label' => $company->getStatus()->label()],
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Company $company): array
    {
        return [
            ...self::summary($company),
            'siren' => $company->getSiren(),
            'address' => $company->getAddress(),
            'postal_code' => $company->getPostalCode(),
            'legal_category' => $company->getLegalCategory(),
            'headquarters' => $company->isHeadquarters(),
            'founded_at' => $company->getFoundedAt()?->format('Y-m-d'),
            'website' => SafeUrl::http($company->getWebsite()),
            'notes' => $company->getNotes(),
            'created_at' => $company->getCreatedAt()->format(DATE_ATOM),
            'updated_at' => $company->getUpdatedAt()->format(DATE_ATOM),
            'statuses' => array_map(static fn (CompanyStatus $s): array => ['value' => $s->value, 'label' => $s->label()], CompanyStatus::cases()),
        ];
    }

    /** @return array<string, mixed> */
    public static function run(ProspectingRun $run): array
    {
        return [
            'id' => $run->getId(),
            'type' => $run->getType(),
            'status' => $run->getStatus()->value,
            'processed' => $run->getProcessedCount(),
            'total' => $run->getTotalCount(),
            'result' => $run->getResult(),
            'error' => $run->getError(),
            'created_at' => $run->getCreatedAt()->format(DATE_ATOM),
            'finished_at' => $run->getFinishedAt()?->format(DATE_ATOM),
        ];
    }
}
