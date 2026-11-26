<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Entity\Company;
use App\Entity\Outreach;
use App\Api\Shared\JsonBody;
use App\Tracking\InputReader;
use App\Entity\CompanyContact;
use App\Profile\ProfileRegistry;
use App\Tracking\ApplicationStatus;
use App\Tracking\ApplicationChannel;
use App\Repository\CompanyRepository;
use App\Repository\OutreachRepository;
use App\Prospecting\Outreach\HookWriter;
use Doctrine\ORM\EntityManagerInterface;
use App\Api\Shared\InvalidInputException;
use App\Prospecting\Outreach\FollowUpPolicy;
use App\Repository\CompanyContactRepository;
use App\Prospecting\Outreach\OutreachManager;
use App\Tracking\InvalidApplicationException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\Contact\OpposedContactException;

/** Démarches de candidature spontanée. Aucune route n'envoie de message. */
final class OutreachController extends AbstractProspectingController
{
    private const array LIMITS = ['role' => 150, 'subject' => 255, 'body' => 20000, 'hook' => 1000, 'notes' => 20000];

    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly CompanyContactRepository $contacts,
        private readonly OutreachRepository $outreaches,
        private readonly OutreachManager $manager,
        private readonly HookWriter $hooks,
        private readonly ProfileRegistry $profiles,
        private readonly EntityManagerInterface $entityManager,
        private readonly Presenter $presenter,
        private readonly FollowUpPolicy $followUps,
    ) {
    }

    #[Route(
        '/prospecting/outreach',
        name: 'api_prospecting_outreach_list',
        methods: ['GET']
    )]
    public function list(): JsonResponse
    {
        $this->requireModule();

        return $this->success(['items' => array_map($this->presenter->outreachSummary(...), $this->outreaches->latest(50))], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route(
        '/prospecting/companies/{id}/outreach',
        name: 'api_prospecting_outreach_create',
        requirements: ['id' => '\d{1,18}'],
        methods: ['POST']
    )]
    public function create(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $company = $this->companies->find($id);
        if ($company === null) {
            return $this->unknown('Entreprise introuvable.');
        }

        $body = JsonBody::read($request);
        try {
            $text = $this->texts($body, ['role', 'hook'], ['contact_id']);
            $role = $text['role'] ?? throw new InvalidInputException(['role' => 'Indiquez le poste visé.']);
            $contact = $this->contact($company, $body['contact_id'] ?? null);
        } catch (InvalidInputException $e) {
            return $this->invalidInput($e);
        }

        if ($this->outreaches->hasDraft($company, $contact)) {
            return $this->error(['message' => 'Un brouillon existe déjà pour ce destinataire : reprenez-le.'], JsonResponse::HTTP_CONFLICT);
        }

        try {
            $outreach = $this->manager->draft($company, $contact, $role, $text['hook'] ?? null, new \DateTimeImmutable());
        } catch (InvalidApplicationException | OpposedContactException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->one($outreach, 'Brouillon créé : rien n\'est envoyé.', JsonResponse::HTTP_CREATED);
    }

    #[Route(
        '/prospecting/companies/{id}/hook',
        name: 'api_prospecting_hook',
        requirements: ['id' => '\d{1,18}'],
        methods: ['POST']
    )]
    public function hook(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $company = $this->companies->find($id);
        if ($company === null) {
            return $this->unknown('Entreprise introuvable.');
        }

        try {
            $role = $this->texts(JsonBody::read($request), ['role'])['role'] ?? throw new InvalidInputException(['role' => 'Indiquez le poste visé.']);
        } catch (InvalidInputException $e) {
            return $this->invalidInput($e);
        }

        $result = $this->hooks->write($company, $role);

        return $this->success(['hook' => $result['hook'], 'message' => $result['note']], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route(
        '/prospecting/outreach/{id}',
        name: 'api_prospecting_outreach',
        requirements: ['id' => '\d{1,18}'],
        methods: ['GET']
    )]
    public function show(int $id): JsonResponse
    {
        $this->requireModule();
        $outreach = $this->outreaches->find($id);

        return $outreach === null ? $this->unknown('Démarche introuvable.') : $this->one($outreach);
    }

    /**
     * Mise à jour partielle. Destinataire, poste, objet et corps : brouillon seulement. `regenerate: true` réapplique les
     * modèles. Canal, CV et notes : à tout moment.
     */
    #[Route(
        '/prospecting/outreach/{id}',
        name: 'api_prospecting_outreach_update',
        requirements: ['id' => '\d{1,18}'],
        methods: ['PATCH']
    )]
    public function update(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $outreach = $this->outreaches->find($id);
        if ($outreach === null) {
            return $this->unknown('Démarche introuvable.');
        }

        $body = JsonBody::read($request);
        $company = $outreach->getCompany();
        $now = new \DateTimeImmutable();

        try {
            $text = $this->texts($body, ['role', 'subject', 'body', 'hook', 'notes'], ['contact_id', 'channel', 'cv', 'regenerate']);

            $channel = $outreach->getChannel();
            if (\array_key_exists('channel', $body)) {
                $channel = $body['channel'] === null || $body['channel'] === '' ? null
                    : (\is_string($body['channel']) ? ApplicationChannel::tryFrom($body['channel']) : null)
                        ?? throw new InvalidInputException(['channel' => 'Canal inconnu.']);
            }

            [$cvId, $cvLabel] = [$outreach->getCvVersionId(), $outreach->getCvVersionLabel()];
            if (\array_key_exists('cv', $body) && $body['cv'] !== $cvId) {
                if ($body['cv'] === null || $body['cv'] === '') {
                    [$cvId, $cvLabel] = [null, null];
                } else {
                    $cv = (\is_string($body['cv']) ? $this->profiles->candidate()?->cvVersion($body['cv']) : null)
                        ?? throw new InvalidInputException(['cv' => 'Version de CV inconnue (voir candidate.yaml).']);
                    [$cvId, $cvLabel] = [$cv->id, $cv->label];
                }
            }

            $regenerate = ($body['regenerate'] ?? false) === true;
            $writes = $regenerate || array_intersect(['role', 'subject', 'body', 'hook', 'contact_id'], array_keys($body)) !== [];
            if ($writes) {
                if (!$outreach->isDraft()) {
                    return $this->error(['message' => 'Seul un brouillon peut être modifié.'], JsonResponse::HTTP_CONFLICT);
                }

                $contact = \array_key_exists('contact_id', $body) ? $this->contact($company, $body['contact_id']) : $outreach->getContact();
                foreach (['role', 'subject', 'body'] as $required) {
                    if (\array_key_exists($required, $body) && ($text[$required] ?? null) === null) {
                        throw new InvalidInputException([$required => 'Ce champ ne peut pas être vide.']);
                    }
                }

                $role = $text['role'] ?? $outreach->getTargetRole();
                $hook = \array_key_exists('hook', $body) ? ($text['hook'] ?? null) : $outreach->getHook();
                [$subject, $message] = $regenerate
                    ? $this->manager->render($company, $contact, $role, $hook)
                    : [$text['subject'] ?? $outreach->getSubject(), $text['body'] ?? $outreach->getBody()];
                $outreach->write($contact, $role, $subject, $message, $hook, $now);
            }
        } catch (InvalidInputException $e) {
            return $this->invalidInput($e);
        } catch (InvalidApplicationException | OpposedContactException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $notes = \array_key_exists('notes', $body) ? ($text['notes'] ?? null) : $outreach->getNotes();
        $outreach->annotate($channel, $cvId, $cvLabel, $notes, $now);
        $this->entityManager->flush();

        return $this->one($outreach, 'Démarche enregistrée.');
    }

    /** `{status, at?, note?}` : consigne ce que **vous** déclarez (envoi, entretien, refus…). */
    #[Route(
        '/prospecting/outreach/{id}/status',
        name: 'api_prospecting_outreach_status',
        requirements: ['id' => '\d{1,18}'],
        methods: ['POST']
    )]
    public function status(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $outreach = $this->outreaches->find($id);
        if ($outreach === null) {
            return $this->unknown('Démarche introuvable.');
        }

        $body = JsonBody::read($request);
        $now = new \DateTimeImmutable();
        $errors = [];

        $status = \is_string($body['status'] ?? null) ? ApplicationStatus::tryFrom($body['status']) : null;
        if ($status === null) {
            $errors['status'] = 'Statut inconnu.';
        }

        $note = $body['note'] ?? null;
        if ($note !== null && (!\is_string($note) || mb_strlen($note) > 500)) {
            $errors['note'] = '500 caractères au maximum.';
        }

        $at = $now;
        try {
            $at = InputReader::date($body['at'] ?? null, $now);
        } catch (\InvalidArgumentException $e) {
            $errors['at'] = $e->getMessage();
        }

        if ($errors !== [] || $status === null) {
            return $this->invalidInput(new InvalidInputException($errors));
        }

        try {
            $this->manager->changeStatus($outreach, $status, $at, \is_string($note) ? InputReader::optionalString($note) : null);
        } catch (InvalidApplicationException $e) {
            return $this->error(['error' => 'invalid_transition', 'message' => $e->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->entityManager->flush();

        return $this->one($outreach, sprintf('Statut : %s.', $status->label()));
    }

    /** `{action: "plan", at: "2026-12-01"}`, `{action: "cancel"}` ou `{action: "done"}` (vous avez relancé). */
    #[Route(
        '/prospecting/outreach/{id}/follow-up',
        name: 'api_prospecting_outreach_follow_up',
        requirements: ['id' => '\d{1,18}'],
        methods: ['POST']
    )]
    public function followUp(int $id, Request $request): JsonResponse
    {
        $this->requireModule();
        $outreach = $this->outreaches->find($id);
        if ($outreach === null) {
            return $this->unknown('Démarche introuvable.');
        }

        $body = JsonBody::read($request);
        $action = $body['action'] ?? null;
        $now = new \DateTimeImmutable();

        try {
            if ($action === 'cancel') {
                $outreach->planFollowUp(null, $now);
                $message = 'Relance annulée.';
            } elseif ($action === 'plan') {
                $at = \is_string($body['at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $body['at']) === 1
                    ? InputReader::anyDate($body['at'])
                    : throw new \InvalidArgumentException();
                $this->followUps->plan($outreach, $at, $now);
                $message = sprintf('Relance prévue le %s.', $at->format('d/m/Y'));
            } elseif ($action === 'done') {
                if ($outreach->getFollowUpAt() === null) {
                    return $this->error(['message' => 'Aucune relance n\'est prévue.'], JsonResponse::HTTP_CONFLICT);
                }

                $this->entityManager->persist($outreach->completeFollowUp($now));
                $message = 'Relance consignée.';
            } else {
                return $this->invalidInput(new InvalidInputException(['action' => 'Valeur attendue : plan, cancel, done.']));
            }
        } catch (InvalidApplicationException $e) {
            return $this->error(['message' => $e->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\InvalidArgumentException) {
            return $this->invalidInput(new InvalidInputException(['at' => 'Date attendue au format 2026-12-01.']));
        }

        $this->entityManager->flush();

        return $this->one($outreach, $message);
    }

    /** Seul un brouillon s'efface : une démarche envoyée fait partie de l'historique (statut « Retirée » pour l'abandonner). */
    #[Route(
        '/prospecting/outreach/{id}',
        name: 'api_prospecting_outreach_delete',
        requirements: ['id' => '\d{1,18}'],
        methods: ['DELETE']
    )]
    public function delete(int $id): JsonResponse
    {
        $this->requireModule();
        $outreach = $this->outreaches->find($id);
        if ($outreach === null) {
            return $this->unknown('Démarche introuvable.');
        }

        if (!$outreach->isDraft()) {
            return $this->error(['message' => 'Seul un brouillon peut être effacé.'], JsonResponse::HTTP_CONFLICT);
        }

        $this->manager->discard($outreach);

        return $this->success(['message' => 'Brouillon effacé.']);
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $texts champs de texte acceptés
     * @param list<string> $others champs acceptés mais lus ailleurs
     *
     * @return array<string, ?string> champs de texte présents, vides ramenés à `null`
     *
     * @throws InvalidInputException
     */
    private function texts(array $body, array $texts, array $others = []): array
    {
        $errors = [];
        foreach (array_diff(array_keys($body), $texts, $others) as $unknown) {
            $errors[(string) $unknown] = 'Champ inconnu.';
        }

        $values = [];
        foreach ($texts as $field) {
            if (!\array_key_exists($field, $body)) {
                continue;
            }

            $value = $body[$field];
            if ($value !== null && !\is_string($value)) {
                $errors[$field] = 'Texte attendu.';
            } elseif (\is_string($value) && mb_strlen($value) > self::LIMITS[$field]) {
                $errors[$field] = sprintf('%d caractères au maximum.', self::LIMITS[$field]);
            } else {
                $values[$field] = $value === null || trim($value) === '' ? null : ($field === 'body' ? $value : trim($value));
            }
        }

        if ($errors !== []) {
            throw new InvalidInputException($errors);
        }

        return $values;
    }

    /** @throws InvalidInputException contact d'une autre entreprise ou inconnu */
    private function contact(Company $company, mixed $id): ?CompanyContact
    {
        if ($id === null || $id === '') {
            return null;
        }

        return (\is_int($id) ? $this->contacts->findOneBy(['id' => $id, 'company' => $company]) : null)
            ?? throw new InvalidInputException(['contact_id' => 'Contact inconnu pour cette entreprise.']);
    }

    private function one(Outreach $outreach, ?string $message = null, int $status = JsonResponse::HTTP_OK): JsonResponse
    {
        return $this->success(
            ['outreach' => $this->presenter->outreach($outreach), ...($message === null ? [] : ['message' => $message])],
            $status,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function unknown(string $message): JsonResponse
    {
        return $this->error(['message' => $message], JsonResponse::HTTP_NOT_FOUND);
    }
}
