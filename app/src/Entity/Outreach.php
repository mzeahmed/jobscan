<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Tracking\ApplicationStatus;
use App\Tracking\ApplicationChannel;
use App\Repository\OutreachRepository;
use App\Tracking\InvalidApplicationException;

/**
 * Candidature spontanée auprès d'une entreprise. Jobscan prépare le message et consigne ce que vous déclarez : il
 * n'envoie rien. Mêmes statuts et mêmes transitions que les candidatures aux offres.
 */
#[ORM\Entity(repositoryClass: OutreachRepository::class)]
#[ORM\Table(name: 'outreach')]
#[ORM\Index(name: 'idx_outreach_company', columns: ['company_id'])]
#[ORM\Index(name: 'idx_outreach_contact', columns: ['contact_id'])]
class Outreach
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20)]
    private string $status = ApplicationStatus::Draft->value;

    #[ORM\Column]
    private \DateTimeImmutable $statusChangedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $respondedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $followUpAt = null;

    /** Quand le rappel de la date courante a été envoyé (remis à zéro si la date change). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $followUpRemindedAt = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $followUpCount = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastFollowUpAt = null;

    /** La personne contactée s'est opposée : plus aucune relance. */
    #[ORM\Column(options: ['default' => false])]
    private bool $followUpBlocked = false;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $cvVersionId = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cvVersionLabel = null;

    #[ORM\Column(length: 20, nullable: true, enumType: ApplicationChannel::class)]
    private ?ApplicationChannel $channel = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Company::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Company $company,
        #[ORM\ManyToOne(targetEntity: CompanyContact::class)]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?CompanyContact $contact,
        #[ORM\Column(length: 150)]
        private string $targetRole,
        #[ORM\Column(length: 255)]
        private string $subject,
        #[ORM\Column(type: Types::TEXT)]
        private string $body,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private ?string $hook,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->statusChangedAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    /** Le message d'une démarche envoyée est un historique : il ne change plus. */
    public function write(?CompanyContact $contact, string $targetRole, string $subject, string $body, ?string $hook, \DateTimeImmutable $now): void
    {
        if (!$this->isDraft()) {
            throw new InvalidApplicationException('Seul un brouillon peut être modifié.');
        }

        $this->contact = $contact;
        $this->targetRole = $targetRole;
        $this->subject = $subject;
        $this->body = $body;
        $this->hook = $hook;
        $this->updatedAt = $now;
    }

    public function annotate(?ApplicationChannel $channel, ?string $cvVersionId, ?string $cvVersionLabel, ?string $notes, \DateTimeImmutable $now): void
    {
        $this->channel = $channel;
        $this->cvVersionId = $cvVersionId;
        $this->cvVersionLabel = $cvVersionLabel;
        $this->notes = $notes;
        $this->updatedAt = $now;
    }

    public function transitionTo(ApplicationStatus $to, \DateTimeImmutable $at, ?string $note = null): OutreachStatusChange
    {
        $from = $this->getStatus();

        if (!$from->canTransitionTo($to)) {
            throw new InvalidApplicationException(sprintf(
                'Transition interdite : %s → %s. %s',
                $from->label(),
                $to->label(),
                $from->isTerminal()
                    ? sprintf('« %s » est un statut final.', $from->label())
                    : 'Statuts possibles : ' . implode(', ', array_map(static fn (ApplicationStatus $s): string => $s->label(), $from->allowedTransitions())) . '.',
            ));
        }

        // Comme pour les candidatures : un brouillon peut consigner après coup un envoi plus ancien.
        if ($from !== ApplicationStatus::Draft && $at < $this->statusChangedAt) {
            throw new InvalidApplicationException(sprintf('La date précède le changement de statut précédent (%s).', $this->statusChangedAt->format('d/m/Y H:i')));
        }

        if ($to === ApplicationStatus::Applied) {
            $this->sentAt ??= $at;
        }

        if ($to->isResponse()) {
            $this->respondedAt ??= $at;
        }

        $this->status = $to->value;
        $this->statusChangedAt = $at;

        // Une réponse (ou la fin de la démarche) arrête les relances.
        if (!$this->awaitsReply()) {
            $this->planFollowUp(null, $at);
        }

        $this->updatedAt = max($this->updatedAt, $at);

        return new OutreachStatusChange($this, $from, $to, $at, $note);
    }

    /** Envoyée et toujours sans réponse : seule situation où une relance a un sens. */
    public function awaitsReply(): bool
    {
        return in_array($this->getStatus(), [ApplicationStatus::Applied, ApplicationStatus::NoResponse], true);
    }

    /** `null` annule. Les conditions (mairie, nombre maximal) sont vérifiées par `FollowUpPolicy`. */
    public function planFollowUp(?\DateTimeImmutable $at, \DateTimeImmutable $now): void
    {
        if ($at != $this->followUpAt) {
            $this->followUpRemindedAt = null;
        }

        $this->followUpAt = $at;
        $this->updatedAt = max($this->updatedAt, $now);
    }

    /** Vous avez relancé : la relance est comptée et consignée dans l'historique. */
    public function completeFollowUp(\DateTimeImmutable $now): OutreachStatusChange
    {
        ++$this->followUpCount;
        $this->lastFollowUpAt = $now;
        $this->planFollowUp(null, $now);
        $this->updatedAt = $now;

        return new OutreachStatusChange($this, $this->getStatus(), $this->getStatus(), $now, sprintf('Relance n°%d envoyée par vous', $this->followUpCount));
    }

    public function snoozeFollowUp(\DateTimeImmutable $now, int $days): void
    {
        $this->planFollowUp($now->modify(sprintf('+%d days', max(1, $days))), $now);
    }

    public function markReminded(\DateTimeImmutable $at): void
    {
        $this->followUpRemindedAt = $at;
    }

    public function isFollowUpDue(\DateTimeImmutable $now): bool
    {
        return $this->followUpAt !== null && $this->followUpAt <= $now && $this->awaitsReply();
    }

    public function blockFollowUps(\DateTimeImmutable $now): void
    {
        $this->followUpBlocked = true;
        $this->planFollowUp(null, $now);
    }

    public function getFollowUpAt(): ?\DateTimeImmutable
    {
        return $this->followUpAt;
    }

    public function getFollowUpRemindedAt(): ?\DateTimeImmutable
    {
        return $this->followUpRemindedAt;
    }

    public function getFollowUpCount(): int
    {
        return $this->followUpCount;
    }

    public function getLastFollowUpAt(): ?\DateTimeImmutable
    {
        return $this->lastFollowUpAt;
    }

    public function areFollowUpsBlocked(): bool
    {
        return $this->followUpBlocked;
    }

    /** La fiche du contact disparaît (effacement) : le lien est retiré, votre courrier reste. */
    public function forgetContact(): void
    {
        $this->contact = null;
    }

    public function isDraft(): bool
    {
        return $this->getStatus() === ApplicationStatus::Draft;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getContact(): ?CompanyContact
    {
        return $this->contact;
    }

    public function getStatus(): ApplicationStatus
    {
        return ApplicationStatus::from($this->status);
    }

    public function getTargetRole(): string
    {
        return $this->targetRole;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getHook(): ?string
    {
        return $this->hook;
    }

    public function getCvVersionId(): ?string
    {
        return $this->cvVersionId;
    }

    public function getCvVersionLabel(): ?string
    {
        return $this->cvVersionLabel;
    }

    public function getChannel(): ?ApplicationChannel
    {
        return $this->channel;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getSentAt(): ?\DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getRespondedAt(): ?\DateTimeImmutable
    {
        return $this->respondedAt;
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
