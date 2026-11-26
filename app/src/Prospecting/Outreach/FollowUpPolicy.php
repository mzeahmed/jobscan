<?php

declare(strict_types=1);

namespace App\Prospecting\Outreach;

use App\Entity\Outreach;
use App\Profile\ProfileRegistry;
use App\Prospecting\CompanyNature;
use App\Profile\InvalidProfileException;
use App\Tracking\InvalidApplicationException;
use App\Prospecting\Config\ProspectingSettings;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingConfiguration;
use App\Prospecting\Config\ProspectingSettingsLoader;

/**
 * Règles de relance : une date n'est que **proposée**, jamais planifiée d'office. Jamais pour une mairie, ni après une
 * réponse ou une opposition, et au plus le nombre réglé dans `prospecting.yaml` (deux au maximum).
 */
final readonly class FollowUpPolicy
{
    private const int FIRST_DAYS = 5;
    private const int SECOND_DAYS = 7;
    private const int MAX = 2;

    public function __construct(
        private ProspectingSettingsLoader $settings,
        private MessageRenderer $renderer,
        private ProfileRegistry $profiles,
    ) {
    }

    /** Pourquoi aucune relance n'est possible ; `null` si elle l'est. */
    public function blockedReason(Outreach $outreach): ?string
    {
        return match (true) {
            $outreach->isDraft() => 'La démarche n\'est pas encore déclarée envoyée.',
            !$outreach->awaitsReply() => 'Une réponse est enregistrée, ou la démarche est terminée.',
            $outreach->areFollowUpsBlocked() => 'La personne contactée s\'est opposée à toute sollicitation.',
            $outreach->getCompany()->getNature() === CompanyNature::TownHall => 'Pas de relance pour une mairie.',
            $outreach->getFollowUpCount() >= $this->max() => sprintf('Nombre maximal de relances atteint (%d).', $this->max()),
            default => null,
        };
    }

    public function max(): int
    {
        return $this->current()->maxFollowUps ?? self::MAX;
    }

    /** Date suggérée, jamais antérieure à aujourd'hui ; `null` si aucune relance n'est possible. */
    public function proposedDate(Outreach $outreach, \DateTimeImmutable $now): ?\DateTimeImmutable
    {
        $from = $outreach->getLastFollowUpAt() ?? $outreach->getSentAt();
        if ($this->blockedReason($outreach) !== null || $from === null) {
            return null;
        }

        $settings = $this->current();
        $days = $outreach->getFollowUpCount() === 0 ? $settings->firstFollowUpDays ?? self::FIRST_DAYS : $settings->secondFollowUpDays ?? self::SECOND_DAYS;

        return max($from->modify(sprintf('+%d days', $days)), $now)->setTime(0, 0);
    }

    /** @throws InvalidApplicationException */
    public function plan(Outreach $outreach, \DateTimeImmutable $at, \DateTimeImmutable $now): void
    {
        $reason = $this->blockedReason($outreach);
        if ($reason !== null) {
            throw new InvalidApplicationException($reason);
        }

        if ($outreach->getSentAt() !== null && $at->format('Y-m-d') < $outreach->getSentAt()->format('Y-m-d')) {
            throw new InvalidApplicationException('La date de relance précède la date d\'envoi.');
        }

        $outreach->planFollowUp($at, $now);
    }

    /** @return array{subject: string, body: string} message à copier */
    public function message(Outreach $outreach): array
    {
        $settings = $this->current();

        try {
            $name = $this->profiles->candidate()?->fullName;
        } catch (InvalidProfileException) {
            $name = null;
        }

        $arguments = [
            $outreach->getContact()?->data()->firstName,
            $outreach->getCompany()->getName(),
            $outreach->getTargetRole(),
            null,
            $name,
        ];

        return [
            'subject' => $this->renderer->subject($settings->followUpSubjectTemplate ?? ProspectingConfiguration::FOLLOW_UP_SUBJECT, ...$arguments),
            'body' => $this->renderer->body($settings->followUpBodyTemplate ?? ProspectingConfiguration::FOLLOW_UP_BODY, ...$arguments),
        ];
    }

    /** Sans fichier de réglages valide, les valeurs par défaut s'appliquent. */
    private function current(): ?ProspectingSettings
    {
        try {
            return $this->settings->load();
        } catch (InvalidSettingsException) {
            return null;
        }
    }
}
