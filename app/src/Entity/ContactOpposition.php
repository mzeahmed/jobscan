<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Repository\ContactOppositionRepository;

/**
 * Ce qui ne doit plus être sollicité ni réimporté. Seule une empreinte est gardée : ni adresse, ni nom, ni SIRET.
 */
#[ORM\Entity(repositoryClass: ContactOppositionRepository::class)]
#[ORM\Table(name: 'contact_opposition')]
#[ORM\UniqueConstraint(name: 'uniq_contact_opposition', columns: ['fingerprint'])]
class ContactOpposition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 64)]
        private string $fingerprint,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
