<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Entity\Company;
use App\Entity\Outreach;
use App\Api\Shared\SafeUrl;
use App\Entity\CompanyContact;
use App\Entity\ProspectingRun;
use App\Profile\ProfileRegistry;
use App\Prospecting\CompanyStatus;
use App\Prospecting\Travel\Origin;
use App\Tracking\ApplicationStatus;
use App\Entity\OutreachStatusChange;
use App\Tracking\ApplicationChannel;
use App\Profile\InvalidProfileException;
use App\Prospecting\Contact\ContactData;
use App\Prospecting\Sirene\SireneReference;
use App\Prospecting\Outreach\FollowUpPolicy;
use App\Repository\CompanyContactRepository;
use App\Prospecting\Contact\EmailQualityAssessor;
use App\Repository\OutreachStatusChangeRepository;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingSettingsLoader;

/** Les textes Sirene sont publiés tels quels, en texte : le front ne les interprète jamais comme du HTML. */
final readonly class Presenter
{
    public function __construct(
        private CompanyContactRepository $contacts,
        private EmailQualityAssessor $assessor,
        private OutreachStatusChangeRepository $history,
        private ProfileRegistry $profiles,
        private FollowUpPolicy $followUps,
        private ProspectingSettingsLoader $settings,
    ) {
    }

    /**
     * La qualité d'une adresse est recalculée à chaque lecture : elle suit le site de l'entreprise.
     *
     * @return list<array<string, mixed>>
     */
    public function contacts(Company $company): array
    {
        return array_map(function (CompanyContact $contact) use ($company): array {
            $data = $contact->data();
            $quality = $data->email === null ? null : $this->assessor->assess($data->email, $company->getWebsite());

            return [
                'id' => $contact->getId(),
                'first_name' => $data->firstName,
                'last_name' => $data->lastName,
                'role' => $data->role,
                'email' => $data->email,
                'linkedin_url' => SafeUrl::http($data->linkedinUrl),
                'email_quality' => $quality === null ? null : ['level' => $quality->level, 'note' => $quality->note],
                'source' => $contact->getSource()->label(),
                'collected_at' => $contact->getCreatedAt()->format(DATE_ATOM),
            ];
        }, $this->contacts->ofCompany($company));
    }

    /** @return array<string, mixed> */
    public function outreachSummary(Outreach $outreach): array
    {
        $contact = $outreach->getContact()?->data();

        return [
            'id' => $outreach->getId(),
            'company' => ['id' => $outreach->getCompany()->getId(), 'name' => $outreach->getCompany()->getName()],
            'recipient' => $contact === null ? null : self::contactName($contact),
            'target_role' => $outreach->getTargetRole(),
            'status' => ['value' => $outreach->getStatus()->value, 'label' => $outreach->getStatus()->label()],
            'sent_at' => $outreach->getSentAt()?->format(DATE_ATOM),
            'updated_at' => $outreach->getUpdatedAt()->format(DATE_ATOM),
            'follow_up_at' => $outreach->getFollowUpAt()?->format('Y-m-d'),
            'follow_up_due' => $outreach->isFollowUpDue(new \DateTimeImmutable()),
        ];
    }

    /** @return array<string, mixed> */
    public function outreach(Outreach $outreach): array
    {
        $contact = $outreach->getContact();
        $data = $contact?->data();
        $quality = $data?->email === null ? null : $this->assessor->assess($data->email, $outreach->getCompany()->getWebsite());
        $status = static fn (ApplicationStatus $s): array => ['value' => $s->value, 'label' => $s->label()];

        return [
            ...$this->outreachSummary($outreach),
            'contact_id' => $contact?->getId(),
            'email' => $data?->email,
            'email_quality' => $quality === null ? null : ['level' => $quality->level, 'note' => $quality->note],
            'subject' => $outreach->getSubject(),
            'body' => $outreach->getBody(),
            'hook' => $outreach->getHook(),
            'editable' => $outreach->isDraft(),
            'channel' => $outreach->getChannel()?->value,
            'cv' => $outreach->getCvVersionId() === null ? null : ['id' => $outreach->getCvVersionId(), 'label' => $outreach->getCvVersionLabel()],
            'notes' => $outreach->getNotes(),
            'allowed_transitions' => array_map($status, $outreach->getStatus()->allowedTransitions()),
            'follow_up' => [
                'count' => $outreach->getFollowUpCount(),
                'max' => $this->followUps->max(),
                'blocked_reason' => $this->followUps->blockedReason($outreach),
                'proposed' => $this->followUps->proposedDate($outreach, new \DateTimeImmutable())?->format('Y-m-d'),
                'message' => $this->followUps->blockedReason($outreach) === null ? $this->followUps->message($outreach) : null,
            ],
            'history' => array_map(static fn (OutreachStatusChange $c): array => [
                'to' => $status($c->getToStatus()),
                'at' => $c->getChangedAt()->format(DATE_ATOM),
                'note' => $c->getNote(),
            ], $this->history->history($outreach)),
            'options' => [
                'channels' => array_map(static fn (ApplicationChannel $c): array => ['value' => $c->value, 'label' => $c->label()], ApplicationChannel::cases()),
                'cv_versions' => $this->cvVersions(),
                'contacts' => array_map(static fn (array $c): array => [
                    'id' => $c['id'],
                    'label' => trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: (string) $c['email'],
                ], $this->contacts($outreach->getCompany())),
            ],
        ];
    }

    private static function contactName(ContactData $data): string
    {
        return trim($data->firstName . ' ' . $data->lastName) ?: (string) $data->email;
    }

    /** @return list<array{id: string, label: string}> */
    private function cvVersions(): array
    {
        try {
            $candidate = $this->profiles->candidate();
            $versions = $candidate === null ? [] : $candidate->cvVersions;
        } catch (InvalidProfileException) {
            // Un profil invalide ne doit pas empêcher d'ouvrir une démarche.
            return [];
        }

        return array_map(static fn ($cv): array => ['id' => $cv->id, 'label' => $cv->label], $versions);
    }

    /** Empreinte du départ courant ; `null` sans réglages valides. */
    public function originKey(): ?string
    {
        try {
            $settings = $this->settings->load();
        } catch (InvalidSettingsException) {
            return null;
        }

        return $settings === null ? null : Origin::key($settings);
    }

    /** @return array<string, mixed> */
    public static function summary(Company $company, ?string $originKey = null): array
    {
        return [
            'travel' => $company->travelFrom($originKey),
            'id' => $company->getId(),
            'name' => $company->getName(),
            'siret' => $company->getSiret(),
            'commune' => $company->getCommune(),
            'naf_code' => $company->getNafCode(),
            'naf_label' => SireneReference::DEFAULT_NAF_CODES[$company->getNafCode() ?? ''] ?? null,
            'employee_range' => SireneReference::employeeRangeLabel($company->getEmployeeRange()),
            'nature' => ['value' => $company->getNature()->value, 'label' => $company->getNature()->label()],
            'status' => ['value' => $company->getStatus()->value, 'label' => $company->getStatus()->label()],
            'score' => $company->getQualificationScore(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Company $company, ?string $originKey = null): array
    {
        return [
            ...self::summary($company, $originKey),
            'siren' => $company->getSiren(),
            'address' => $company->getAddress(),
            'postal_code' => $company->getPostalCode(),
            'legal_category' => $company->getLegalCategory(),
            'sole_trader' => $company->isSoleTrader(),
            'headquarters' => $company->isHeadquarters(),
            'founded_at' => $company->getFoundedAt()?->format('Y-m-d'),
            'website' => SafeUrl::http($company->getWebsite()),
            'notes' => $company->getNotes(),
            'qualification' => $company->getQualificationDetails() === null ? null : [
                ...$company->getQualificationDetails(),
                'score' => $company->getQualificationScore(),
                'at' => $company->getQualifiedAt()?->format(DATE_ATOM),
            ],
            'created_at' => $company->getCreatedAt()->format(DATE_ATOM),
            'updated_at' => $company->getUpdatedAt()->format(DATE_ATOM),
            'statuses' => array_map(static fn (CompanyStatus $s): array => ['value' => $s->value, 'label' => $s->label()], CompanyStatus::cases()),
        ];
    }

    /** @return array<string, mixed> */
    public static function run(ProspectingRun $run): array
    {
        return [
            'id' => $run->getId(),
            'type' => $run->getType(),
            'status' => $run->getStatus()->value,
            'processed' => $run->getProcessedCount(),
            'total' => $run->getTotalCount(),
            'result' => $run->getResult(),
            'error' => $run->getError(),
            'created_at' => $run->getCreatedAt()->format(DATE_ATOM),
            'finished_at' => $run->getFinishedAt()?->format(DATE_ATOM),
        ];
    }
}
