<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Prospecting\Contact\ContactData;
use App\Prospecting\Contact\Fingerprint;
use App\Prospecting\Contact\ContactSource;
use App\Repository\CompanyContactRepository;

/** Personne ou adresse à contacter dans une entreprise. Donnée personnelle : sa source et sa date sont conservées. */
#[ORM\Entity(repositoryClass: CompanyContactRepository::class)]
#[ORM\Table(name: 'company_contact')]
#[ORM\Index(name: 'idx_company_contact_company', columns: ['company_id'])]
#[ORM\Index(name: 'idx_company_contact_email', columns: ['email_fingerprint'])]
class CompanyContact
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $lastName = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $role = null;

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $emailFingerprint = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $linkedinUrl = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Company::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Company $company,
        ContactData $data,
        #[ORM\Column(length: 30, enumType: ContactSource::class)]
        private ContactSource $source,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->update($data, $createdAt);
    }

    public function update(ContactData $data, \DateTimeImmutable $now): void
    {
        $this->firstName = $data->firstName;
        $this->lastName = $data->lastName;
        $this->role = $data->role;
        $this->email = $data->email;
        $this->emailFingerprint = $data->email === null ? null : Fingerprint::email($data->email);
        $this->linkedinUrl = $data->linkedinUrl;
        $this->updatedAt = $now;
    }

    public function data(): ContactData
    {
        return new ContactData($this->firstName, $this->lastName, $this->role, $this->email, $this->linkedinUrl);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getSource(): ContactSource
    {
        return $this->source;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
