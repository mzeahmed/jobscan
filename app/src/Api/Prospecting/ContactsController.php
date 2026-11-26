<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Entity\Company;
use App\Api\Shared\JsonBody;
use App\Entity\CompanyContact;
use App\Repository\CompanyRepository;
use App\Prospecting\Contact\ContactData;
use App\Prospecting\Contact\Fingerprint;
use Doctrine\ORM\EntityManagerInterface;
use App\Api\Shared\InvalidInputException;
use App\Prospecting\Sirene\OfficerLookup;
use App\Prospecting\Contact\ContactSource;
use App\Prospecting\Contact\ContactPrivacy;
use App\Prospecting\Sirene\SireneException;
use App\Repository\CompanyContactRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\Contact\OpposedContactException;

/**
 * Contacts d'une entreprise (`/api/v1/prospecting/companies/{id}/contacts`) et dirigeants publiés. Chaque écriture
 * renvoie la liste à jour. Une personne opposée n'est jamais enregistrée.
 */
#[Route('/prospecting/companies/{id}', requirements: ['id' => '\d{1,18}', 'contact' => '\d{1,18}'])]
final class ContactsController extends AbstractProspectingController
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly CompanyContactRepository $contacts,
        private readonly ContactPrivacy $privacy,
        private readonly OfficerLookup $officers,
        private readonly EntityManagerInterface $entityManager,
        private readonly Presenter $presenter,
    ) {
    }

    #[Route(
        '/contacts',
        name: 'api_prospecting_contact_add',
        methods: ['POST']
    )]
    public function add(int $id, Request $request): JsonResponse
    {
        $company = $this->company($id);
        if ($company === null) {
            return $this->unknown('Entreprise introuvable.');
        }

        $body = JsonBody::read($request);
        $source = ContactSource::tryFrom(\is_string($body['source'] ?? 'manual') ? ($body['source'] ?? 'manual') : '');
        unset($body['source']);

        try {
            if ($source === null) {
                throw new InvalidInputException(['source' => 'Source inconnue.']);
            }

            $data = ContactInput::read($body);
            $this->assertAcceptable($company, $data);
        } catch (InvalidInputException $e) {
            return $this->invalidInput($e);
        }

        $this->entityManager->persist(new CompanyContact($company, $data, $source, new \DateTimeImmutable()));
        $this->entityManager->flush();

        return $this->list($company, 'Contact ajouté.', JsonResponse::HTTP_CREATED);
    }

    #[Route(
        '/contacts/{contact}',
        name: 'api_prospecting_contact_update',
        methods: ['PATCH']
    )]
    public function update(int $id, int $contact, Request $request): JsonResponse
    {
        $company = $this->company($id);
        $found = $company === null ? null : $this->contact($company, $contact);
        if ($company === null || $found === null) {
            return $this->unknown('Contact introuvable.');
        }

        try {
            $data = ContactInput::read(JsonBody::read($request), $found->data());
            $this->assertAcceptable($company, $data, $found);
        } catch (InvalidInputException $e) {
            return $this->invalidInput($e);
        }

        $found->update($data, new \DateTimeImmutable());
        $this->entityManager->flush();

        return $this->list($company, 'Contact enregistré.');
    }

    #[Route(
        '/contacts/{contact}',
        name: 'api_prospecting_contact_delete',
        methods: ['DELETE']
    )]
    public function delete(int $id, int $contact): JsonResponse
    {
        $company = $this->company($id);
        $found = $company === null ? null : $this->contact($company, $contact);
        if ($company === null || $found === null) {
            return $this->unknown('Contact introuvable.');
        }

        $this->entityManager->remove($found);
        $this->entityManager->flush();

        return $this->list($company, 'Contact effacé.');
    }

    #[Route(
        '/contacts/{contact}/opposition',
        name: 'api_prospecting_contact_oppose',
        methods: ['POST']
    )]
    public function oppose(int $id, int $contact): JsonResponse
    {
        $company = $this->company($id);
        $found = $company === null ? null : $this->contact($company, $contact);
        if ($company === null || $found === null) {
            return $this->unknown('Contact introuvable.');
        }

        $this->privacy->oppose($found);

        return $this->list($company, 'Opposition enregistrée : la fiche est effacée et ne pourra plus être ajoutée.');
    }

    #[Route(
        '/officers',
        name: 'api_prospecting_officers',
        methods: ['GET']
    )]
    public function officers(int $id): JsonResponse
    {
        $company = $this->company($id);
        if ($company === null) {
            return $this->unknown('Entreprise introuvable.');
        }

        try {
            $officers = $this->officers->find($company->getSiren());
        } catch (SireneException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_BAD_GATEWAY);
        }

        $known = array_map(
            static fn (CompanyContact $c): string => Fingerprint::person($company->getSiren(), (string) $c->data()->firstName, (string) $c->data()->lastName),
            $this->contacts->ofCompany($company),
        );
        $items = [];
        foreach ($officers as $officer) {
            if (!$this->privacy->isPersonOpposed($company, $officer->firstName, $officer->lastName)) {
                $items[] = [
                    'first_name' => $officer->firstName,
                    'last_name' => $officer->lastName,
                    'role' => $officer->role,
                    'already_added' => \in_array(Fingerprint::person($company->getSiren(), $officer->firstName, $officer->lastName), $known, true),
                ];
            }
        }

        return $this->success(['items' => $items], headers: ['Cache-Control' => 'no-store']);
    }

    /** @throws InvalidInputException */
    private function assertAcceptable(Company $company, ContactData $data, ?CompanyContact $current = null): void
    {
        try {
            $this->privacy->assertAllowed($company, $data);
        } catch (OpposedContactException $e) {
            throw new InvalidInputException([$e->field => $e->getMessage()]);
        }

        if ($data->email !== null) {
            foreach ($this->contacts->byEmailFingerprint(Fingerprint::email($data->email)) as $same) {
                if ($same !== $current && $same->getCompany()->getId() === $company->getId()) {
                    throw new InvalidInputException(['email' => 'Cette adresse est déjà enregistrée pour cette entreprise.']);
                }
            }
        }
    }

    private function company(int $id): ?Company
    {
        $this->requireModule();

        return $this->companies->find($id);
    }

    private function contact(Company $company, int $id): ?CompanyContact
    {
        return $this->contacts->findOneBy(['id' => $id, 'company' => $company]);
    }

    private function list(Company $company, string $message, int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        return $this->success(
            ['message' => $message, 'contacts' => $this->presenter->contacts($company)],
            $status,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function unknown(string $message): JsonResponse
    {
        return $this->error(['message' => $message], JsonResponse::HTTP_NOT_FOUND);
    }
}
