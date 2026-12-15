<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Entity\Company;
use App\Api\Shared\JsonBody;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Api\Shared\InvalidInputException;
use App\Prospecting\Sirene\RegistrySearch;
use App\Prospecting\Contact\ContactPrivacy;
use App\Prospecting\Sirene\SireneException;
use App\Prospecting\Sirene\SireneReference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use App\Prospecting\Sirene\MappedEstablishment;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Ajouter une entreprise que le scan n'a pas trouvée (par exemple depuis une offre) : vous la choisissez au registre. */
final class RegistryController extends AbstractProspectingController
{
    public function __construct(
        private readonly RegistrySearch $registry,
        private readonly CompanyRepository $companies,
        private readonly ContactPrivacy $privacy,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route(
        '/prospecting/registry',
        name: 'api_prospecting_registry',
        methods: ['GET']
    )]
    public function search(Request $request): JsonResponse
    {
        $this->requireModule();
        $query = trim((string) $request->query->get('q', ''));
        if (mb_strlen($query) < 3 || mb_strlen($query) > 100) {
            return $this->invalidInput(new InvalidInputException(['q' => 'Entre 3 et 100 caractères.']));
        }

        try {
            $found = $this->registry->search($query);
        } catch (SireneException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_BAD_GATEWAY);
        }

        $forgotten = $this->privacy->opposedEstablishments(array_map(static fn (MappedEstablishment $e): string => $e->siret, $found));
        $items = [];
        foreach ($found as $establishment) {
            if (!\in_array($establishment->siret, $forgotten, true)) {
                $items[] = [
                    'siret' => $establishment->siret,
                    'name' => $establishment->name,
                    'commune' => $establishment->commune,
                    'activity' => SireneReference::DEFAULT_NAF_CODES[$establishment->nafCode ?? ''] ?? $establishment->nafCode,
                    'company_id' => $this->companies->findOneBy(['siret' => $establishment->siret])?->getId(),
                ];
            }
        }

        return $this->success(['items' => $items], headers: ['Cache-Control' => 'no-store']);
    }

    /** `{siret}` : les données sont relues au registre, jamais reprises du client. */
    #[Route(
        '/prospecting/companies',
        name: 'api_prospecting_company_add',
        methods: ['POST']
    )]
    public function add(Request $request): JsonResponse
    {
        $this->requireModule();
        $siret = JsonBody::read($request)['siret'] ?? null;
        if (!\is_string($siret) || preg_match('/^\d{14}$/', $siret) !== 1) {
            return $this->invalidInput(new InvalidInputException(['siret' => 'SIRET à 14 chiffres attendu.']));
        }

        $known = $this->companies->findOneBy(['siret' => $siret]);
        if ($known !== null) {
            return $this->success(['message' => 'Cette entreprise est déjà dans la liste.', 'id' => $known->getId()]);
        }

        if ($this->privacy->opposedEstablishments([$siret]) !== []) {
            return $this->error(['message' => 'Cet établissement a été effacé à votre demande : il ne peut pas être réimporté.'], JsonResponse::HTTP_CONFLICT);
        }

        try {
            $found = array_find($this->registry->search($siret), static fn (MappedEstablishment $e): bool => $e->siret === $siret);
        } catch (SireneException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_BAD_GATEWAY);
        }

        if ($found === null) {
            return $this->error(['message' => 'Siège actif introuvable au registre pour ce SIRET.'], JsonResponse::HTTP_NOT_FOUND);
        }

        $company = Company::fromSirene($found, new \DateTimeImmutable());
        $this->entityManager->persist($company);
        $this->entityManager->flush();

        return $this->success(['message' => 'Entreprise ajoutée.', 'id' => $company->getId()], JsonResponse::HTTP_CREATED);
    }
}
