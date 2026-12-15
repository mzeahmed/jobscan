<?php

declare(strict_types=1);

namespace App\Entity;

use App\Prospecting\RunStatus;
use Doctrine\ORM\Mapping as ORM;
use App\Repository\ProspectingRunRepository;

/**
 * Tâche longue de prospection : créée en attente, exécutée par `app:prospecting:work`.
 *
 * Les changements d'état passent par des requêtes conditionnelles (`RunQueue`) : deux processus ne peuvent pas prendre
 * la même tâche. Cette entité ne sert qu'à la créer et à la lire.
 */
#[ORM\Entity(repositoryClass: ProspectingRunRepository::class)]
#[ORM\Table(name: 'prospecting_run')]
#[ORM\Index(name: 'idx_prospecting_run_status', columns: ['status'])]
class ProspectingRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: RunStatus::class)]
    private RunStatus $status = RunStatus::Queued;

    #[ORM\Column]
    private int $processedCount = 0;

    #[ORM\Column(nullable: true)]
    private ?int $totalCount = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(nullable: true)]
    private ?array $result = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $error = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $heartbeatAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /** @param array<string, mixed> $parameters */
    public function __construct(
        #[ORM\Column(length: 40)]
        private string $type,
        #[ORM\Column]
        private array $parameters,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /** @return array<string, mixed> */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    public function getStatus(): RunStatus
    {
        return $this->status;
    }

    public function getProcessedCount(): int
    {
        return $this->processedCount;
    }

    public function getTotalCount(): ?int
    {
        return $this->totalCount;
    }

    /** @return array<string, mixed>|null */
    public function getResult(): ?array
    {
        return $this->result;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getHeartbeatAt(): ?\DateTimeImmutable
    {
        return $this->heartbeatAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }
}
