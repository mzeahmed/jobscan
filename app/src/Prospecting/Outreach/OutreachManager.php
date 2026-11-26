<?php

declare(strict_types=1);

namespace App\Prospecting\Outreach;

use App\Entity\Company;
use App\Entity\Outreach;
use App\Entity\CompanyContact;
use App\Profile\ProfileRegistry;
use App\Tracking\ApplicationStatus;
use App\Entity\OutreachStatusChange;
use Doctrine\ORM\EntityManagerInterface;
use App\Prospecting\Contact\ContactPrivacy;
use App\Tracking\InvalidApplicationException;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Contact\OpposedContactException;
use App\Prospecting\Config\ProspectingSettingsLoader;

/** Brouillons et suivi des démarches. Aucun envoi : seul ce que vous déclarez est consigné. */
final readonly class OutreachManager
{
    public function __construct(
        private ProspectingSettingsLoader $settings,
        private MessageRenderer $renderer,
        private ProfileRegistry $profiles,
        private ContactPrivacy $privacy,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws InvalidApplicationException modèles absents ou invalides
     * @throws OpposedContactException
     */
    public function draft(Company $company, ?CompanyContact $contact, string $role, ?string $hook, \DateTimeImmutable $now): Outreach
    {
        [$subject, $body] = $this->render($company, $contact, $role, $hook);
        $outreach = new Outreach($company, $contact, $role, $subject, $body, $hook, $now);
        $this->entityManager->persist($outreach);
        $this->entityManager->persist(new OutreachStatusChange($outreach, null, ApplicationStatus::Draft, $now));

        return $outreach;
    }

    /**
     * @return array{0: string, 1: string} objet et corps d'après les modèles actuels
     *
     * @throws InvalidApplicationException
     * @throws OpposedContactException
     */
    public function render(Company $company, ?CompanyContact $contact, string $role, ?string $hook): array
    {
        try {
            $settings = $this->settings->load() ?? throw new InvalidApplicationException('prospecting.yaml est absent : lancez app:prospecting:init.');
        } catch (InvalidSettingsException $e) {
            throw new InvalidApplicationException($e->getMessage(), previous: $e);
        }

        if ($contact !== null) {
            $this->privacy->assertAllowed($company, $contact->data());
        }

        $arguments = [$contact?->data()->firstName, $company->getName(), $role, $hook, $this->profiles->candidate()?->fullName];

        return [
            $this->renderer->subject($settings->subjectTemplate, ...$arguments),
            $this->renderer->body($settings->bodyTemplate, ...$arguments),
        ];
    }

    /** Efface un brouillon et son historique (SQLite n'applique pas les suppressions en cascade). */
    public function discard(Outreach $outreach): void
    {
        $this->privacy->removeOutreach($outreach);
        $this->entityManager->flush();
    }

    /** @throws InvalidApplicationException transition interdite ou date incohérente */
    public function changeStatus(Outreach $outreach, ApplicationStatus $to, \DateTimeImmutable $at, ?string $note = null): void
    {
        $this->entityManager->persist($outreach->transitionTo($to, $at, $note));
    }
}
