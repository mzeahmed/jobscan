<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use App\Tracking\ApplicationStatus;
use App\Repository\OutreachStatusChangeRepository;

/** Une ligne de l'historique d'une démarche. */
#[ORM\Entity(repositoryClass: OutreachStatusChangeRepository::class)]
#[ORM\Table(name: 'outreach_status_change')]
#[ORM\Index(name: 'idx_outreach_status_change_outreach', columns: ['outreach_id'])]
class OutreachStatusChange
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $fromStatus;

    #[ORM\Column(length: 20)]
    private string $toStatus;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $note;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Outreach::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Outreach $outreach,
        ?ApplicationStatus $from,
        ApplicationStatus $to,
        #[ORM\Column]
        private \DateTimeImmutable $changedAt,
        ?string $note = null,
    ) {
        $this->fromStatus = $from?->value;
        $this->toStatus = $to->value;
        $this->note = $note === null || trim($note) === '' ? null : mb_substr(trim($note), 0, 500);
    }

    public function getOutreach(): Outreach
    {
        return $this->outreach;
    }

    public function getFromStatus(): ?ApplicationStatus
    {
        return $this->fromStatus === null ? null : ApplicationStatus::from($this->fromStatus);
    }

    public function getToStatus(): ApplicationStatus
    {
        return ApplicationStatus::from($this->toStatus);
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getChangedAt(): \DateTimeImmutable
    {
        return $this->changedAt;
    }
}
