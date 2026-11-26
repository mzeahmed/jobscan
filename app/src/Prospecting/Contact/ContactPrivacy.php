<?php

declare(strict_types=1);

namespace App\Prospecting\Contact;

use App\Entity\Company;
use App\Entity\CompanyContact;
use App\Entity\ContactOpposition;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\CompanyContactRepository;
use App\Repository\ContactOppositionRepository;

/** Droits des personnes contactées : opposition, accès, effacement, durée de conservation. */
final readonly class ContactPrivacy
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CompanyContactRepository $contacts,
        private CompanyRepository $companies,
        private ContactOppositionRepository $oppositions,
    ) {
    }

    /** @throws OpposedContactException */
    public function assertAllowed(Company $company, ContactData $data): void
    {
        if ($data->email !== null && $this->oppositions->opposedAmong([Fingerprint::email($data->email)]) !== []) {
            throw new OpposedContactException('email');
        }

        if ($data->firstName !== null && $data->lastName !== null && $this->isPersonOpposed($company, $data->firstName, $data->lastName)) {
            throw new OpposedContactException('last_name');
        }
    }

    public function isPersonOpposed(Company $company, string $firstName, string $lastName): bool
    {
        return $this->oppositions->opposedAmong([Fingerprint::person($company->getSiren(), $firstName, $lastName)]) !== [];
    }

    /**
     * @param list<string> $sirets
     *
     * @return list<string> ceux qui ne doivent plus être importés
     */
    public function opposedEstablishments(array $sirets): array
    {
        $byFingerprint = [];
        foreach ($sirets as $siret) {
            $byFingerprint[Fingerprint::establishment($siret)] = $siret;
        }

        return array_values(array_intersect_key($byFingerprint, array_flip($this->oppositions->opposedAmong(array_keys($byFingerprint)))));
    }

    /** Opposition d'un contact enregistré : on retient son adresse et son nom, puis on efface ses fiches. */
    public function oppose(CompanyContact $contact): int
    {
        $data = $contact->data();
        $targets = [$contact];
        $fingerprints = $this->personFingerprints($contact);

        if ($data->email !== null) {
            $fingerprints[] = Fingerprint::email($data->email);
            foreach ($this->contacts->byEmailFingerprint(Fingerprint::email($data->email)) as $same) {
                $targets[(int) $same->getId()] = $same;
                $fingerprints = [...$fingerprints, ...$this->personFingerprints($same)];
            }
        }

        return $this->record($fingerprints, array_values(array_unique($targets, SORT_REGULAR)));
    }

    /** @return int nombre de fiches effacées */
    public function opposeEmail(string $email): int
    {
        $found = $this->contacts->byEmailFingerprint(Fingerprint::email($email));
        $fingerprints = [Fingerprint::email($email)];
        foreach ($found as $contact) {
            $fingerprints = [...$fingerprints, ...$this->personFingerprints($contact)];
        }

        return $this->record($fingerprints, $found);
    }

    /** @return int nombre de fiches effacées */
    public function erase(string $email): int
    {
        return $this->record([], $this->contacts->byEmailFingerprint(Fingerprint::email($email)));
    }

    /**
     * Efface un établissement et ses contacts, et empêche un scan de le réimporter (entrepreneur individuel : son nom
     * est une donnée personnelle).
     */
    public function forgetEstablishment(string $siret): bool
    {
        $company = $this->companies->findOneBy(['siret' => $siret]);
        if ($company !== null) {
            foreach ($this->contacts->ofCompany($company) as $contact) {
                $this->entityManager->remove($contact);
            }

            $this->entityManager->remove($company);
        }

        $this->record([Fingerprint::establishment($siret)], []);

        return $company !== null;
    }

    /**
     * Tout ce qui est détenu sur une adresse, y compris les notes d'entreprise qui la citent.
     *
     * @return array<string, mixed>
     */
    public function export(string $email): array
    {
        return [
            'email' => $email,
            'opposed' => $this->oppositions->opposedAmong([Fingerprint::email($email)]) !== [],
            'contacts' => array_map(static function (CompanyContact $contact): array {
                $data = $contact->data();

                return [
                    'company' => $contact->getCompany()->getName(),
                    'siret' => $contact->getCompany()->getSiret(),
                    'first_name' => $data->firstName,
                    'last_name' => $data->lastName,
                    'role' => $data->role,
                    'email' => $data->email,
                    'linkedin_url' => $data->linkedinUrl,
                    'source' => $contact->getSource()->value,
                    'collected_at' => $contact->getCreatedAt()->format(DATE_ATOM),
                    'updated_at' => $contact->getUpdatedAt()->format(DATE_ATOM),
                ];
            }, $this->contacts->byEmailFingerprint(Fingerprint::email($email))),
            'company_notes' => array_map(
                static fn (Company $company): array => ['company' => $company->getName(), 'notes' => $company->getNotes()],
                $this->companies->withNotesContaining($email),
            ),
        ];
    }

    /** Fiches non modifiées depuis plus de `$days` jours (30 au minimum). */
    public function purge(int $days, bool $dryRun, \DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        if ($days < 30) {
            throw new \InvalidArgumentException('La durée de conservation est de 30 jours au minimum.');
        }

        $stale = $this->contacts->untouchedSince($now->modify(sprintf('-%d days', $days)));

        return $dryRun ? count($stale) : $this->record([], $stale);
    }

    /** @return list<string> */
    private function personFingerprints(CompanyContact $contact): array
    {
        $data = $contact->data();

        return $data->firstName === null || $data->lastName === null
            ? []
            : [Fingerprint::person($contact->getCompany()->getSiren(), $data->firstName, $data->lastName)];
    }

    /**
     * @param list<string> $fingerprints
     * @param list<CompanyContact> $contacts
     */
    private function record(array $fingerprints, array $contacts): int
    {
        $fingerprints = array_values(array_unique($fingerprints));
        foreach (array_diff($fingerprints, $this->oppositions->opposedAmong($fingerprints)) as $fingerprint) {
            $this->entityManager->persist(new ContactOpposition($fingerprint, new \DateTimeImmutable()));
        }

        foreach ($contacts as $contact) {
            $this->entityManager->remove($contact);
        }

        $this->entityManager->flush();

        return count($contacts);
    }
}
