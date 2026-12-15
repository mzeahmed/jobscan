<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Prospecting\Travel\Point;
use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use App\Repository\CompanyRepository;
use App\Prospecting\Sirene\MappedEstablishment;
use App\Prospecting\Qualification\Qualification;

/**
 * Établissement à prospecter, identifié par son SIRET. Les données légales viennent de Sirene ; statut, site et notes
 * sont les vôtres et ne sont jamais écrasés par un nouveau scan.
 */
#[ORM\Entity(repositoryClass: CompanyRepository::class)]
#[ORM\Table(name: 'company')]
#[ORM\UniqueConstraint(name: 'uniq_company_siret', columns: ['siret'])]
#[ORM\Index(name: 'idx_company_commune', columns: ['commune'])]
#[ORM\Index(name: 'idx_company_status', columns: ['status'])]
class Company
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: CompanyStatus::class)]
    private CompanyStatus $status = CompanyStatus::ToContact;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $website = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(nullable: true)]
    private ?float $latitude = null;

    #[ORM\Column(nullable: true)]
    private ?float $longitude = null;

    /** Faux : seul le centre de la commune est connu. */
    #[ORM\Column(nullable: true)]
    private ?bool $locationPrecise = null;

    #[ORM\Column(nullable: true)]
    private ?float $travelMinutes = null;

    #[ORM\Column(nullable: true)]
    private ?float $travelKm = null;

    /** Empreinte du point de départ pour lequel le trajet a été cherché (même en vain). */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $travelOrigin = null;

    #[ORM\Column(nullable: true)]
    private ?int $qualificationScore = null;

    /** @var array{signals: list<array{label: string, weight: int, evidence: string}>, unknown: list<string>, pages: int}|null */
    #[ORM\Column(nullable: true)]
    private ?array $qualificationDetails = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $qualifiedAt = null;

    public function __construct(
        #[ORM\Column(length: 14)]
        private string $siret,
        #[ORM\Column(length: 9)]
        private string $siren,
        #[ORM\Column(length: 255)]
        private string $name,
        #[ORM\Column(length: 20, enumType: CompanyNature::class)]
        private CompanyNature $nature,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $address = null,
        #[ORM\Column(length: 10, nullable: true)]
        private ?string $postalCode = null,
        #[ORM\Column(length: 100, nullable: true)]
        private ?string $commune = null,
        #[ORM\Column(length: 2, nullable: true)]
        private ?string $employeeRange = null,
        #[ORM\Column(length: 10, nullable: true)]
        private ?string $nafCode = null,
        #[ORM\Column(length: 4, nullable: true)]
        private ?string $legalCategory = null,
        #[ORM\Column]
        private bool $headquarters = false,
        #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
        private ?\DateTimeImmutable $foundedAt = null,
    ) {
        $this->updatedAt = $createdAt;
    }

    public static function fromSirene(MappedEstablishment $e, \DateTimeImmutable $now): self
    {
        return new self($e->siret, $e->siren ?? substr($e->siret, 0, 9), $e->name, $e->nature, $now, $e->address, $e->postalCode, $e->commune, $e->employeeRange, $e->nafCode, $e->legalCategory, $e->headquarters, $e->foundedAt);
    }

    /** @param array{minutes: float, km: float}|null $route */
    public function recordTravel(?Point $point, ?array $route, string $originKey, \DateTimeImmutable $now): void
    {
        $this->latitude = $point?->lat;
        $this->longitude = $point?->lon;
        $this->locationPrecise = $point?->precise;
        $this->travelMinutes = $route['minutes'] ?? null;
        $this->travelKm = $route['km'] ?? null;
        $this->travelOrigin = $originKey;
        $this->updatedAt = max($this->updatedAt, $now);
    }

    /** @return array{minutes: float, km: float, precise: bool}|null trajet depuis ce départ-là, s'il est connu */
    public function travelFrom(?string $originKey): ?array
    {
        return $originKey !== null && $this->travelOrigin === $originKey && $this->travelMinutes !== null && $this->travelKm !== null
            ? ['minutes' => $this->travelMinutes, 'km' => $this->travelKm, 'precise' => $this->locationPrecise === true]
            : null;
    }

    public function qualify(Qualification $result, \DateTimeImmutable $now): void
    {
        $this->qualificationScore = $result->score;
        $this->qualificationDetails = ['signals' => $result->signals, 'unknown' => $result->unknown, 'pages' => $result->pages];
        $this->qualifiedAt = $now;
    }

    public function getQualificationScore(): ?int
    {
        return $this->qualificationScore;
    }

    /** @return array{signals: list<array{label: string, weight: int, evidence: string}>, unknown: list<string>, pages: int}|null */
    public function getQualificationDetails(): ?array
    {
        return $this->qualificationDetails;
    }

    public function getQualifiedAt(): ?\DateTimeImmutable
    {
        return $this->qualifiedAt;
    }

    /** Ce que vous saisissez vous-même. */
    public function annotate(CompanyStatus $status, ?string $website, ?string $notes, \DateTimeImmutable $now): void
    {
        $this->status = $status;
        // Un autre site : l'ancien score ne le concerne plus.
        if ($website !== $this->website) {
            $this->qualificationScore = $this->qualificationDetails = $this->qualifiedAt = null;
        }

        $this->website = $website;
        $this->notes = $notes;
        $this->updatedAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSiret(): string
    {
        return $this->siret;
    }

    public function getSiren(): string
    {
        return $this->siren;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getNature(): CompanyNature
    {
        return $this->nature;
    }

    public function getStatus(): CompanyStatus
    {
        return $this->status;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function getCommune(): ?string
    {
        return $this->commune;
    }

    public function getEmployeeRange(): ?string
    {
        return $this->employeeRange;
    }

    public function getNafCode(): ?string
    {
        return $this->nafCode;
    }

    public function getLegalCategory(): ?string
    {
        return $this->legalCategory;
    }

    /** Entrepreneur individuel (catégorie juridique INSEE 1000) : sa dénomination est le nom d'une personne. */
    public function isSoleTrader(): bool
    {
        return str_starts_with((string) $this->legalCategory, '1');
    }

    public function isHeadquarters(): bool
    {
        return $this->headquarters;
    }

    public function getFoundedAt(): ?\DateTimeImmutable
    {
        return $this->foundedAt;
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
