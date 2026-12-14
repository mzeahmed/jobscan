<?php

declare(strict_types=1);

namespace App\Api\Prospecting;

use App\Api\Shared\JsonBody;
use App\Prospecting\ScanTask;
use App\Prospecting\Travel\DistanceTask;
use App\Api\Shared\InvalidInputException;
use App\Repository\ProspectingRunRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Prospecting\Qualification\QualificationTask;

/** `POST /api/v1/prospecting/runs` met un scan, un calcul de trajets ou une qualification en attente ; `GET` suit les tâches. */
final class RunsController extends AbstractProspectingController
{
    public function __construct(private readonly ProspectingRunRepository $runs)
    {
    }

    #[Route(
        '/prospecting/runs',
        name: 'api_prospecting_runs',
        methods: ['GET']
    )]
    public function list(): JsonResponse
    {
        $this->requireModule();

        return $this->success(['items' => array_map(Presenter::run(...), $this->runs->latest(5))], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route(
        '/prospecting/runs/{id}',
        name: 'api_prospecting_run',
        requirements: ['id' => '\d{1,18}'],
        methods: ['GET']
    )]
    public function show(int $id): JsonResponse
    {
        $this->requireModule();
        $run = $this->runs->find($id);

        return $run === null
            ? $this->error(['message' => 'Tâche introuvable.'], JsonResponse::HTTP_NOT_FOUND)
            : $this->success(['run' => Presenter::run($run)], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route(
        '/prospecting/runs',
        name: 'api_prospecting_runs_start',
        methods: ['POST']
    )]
    public function start(Request $request): JsonResponse
    {
        $this->requireModule();

        $body = JsonBody::read($request);
        $type = $body['type'] ?? null;
        if (!\in_array($type, [ScanTask::TYPE, DistanceTask::TYPE, QualificationTask::TYPE], true)) {
            return $this->invalidInput(new InvalidInputException(['type' => 'Valeur attendue : scan, distances, qualification.']));
        }

        $parameters = [];
        if ($type === QualificationTask::TYPE) {
            $errors = [];
            foreach (array_diff(array_keys($body), ['type', 'limit', 'only_unqualified']) as $unknown) {
                $errors[(string) $unknown] = 'Champ inconnu.';
            }

            $limit = \array_key_exists('limit', $body) ? $body['limit'] : QualificationTask::DEFAULT_LIMIT;
            if (!\is_int($limit) || $limit < 1 || $limit > QualificationTask::MAX_LIMIT) {
                $errors['limit'] = sprintf('Entier entre 1 et %d attendu.', QualificationTask::MAX_LIMIT);
            }

            $onlyUnqualified = \array_key_exists('only_unqualified', $body) ? $body['only_unqualified'] : true;
            if (!\is_bool($onlyUnqualified)) {
                $errors['only_unqualified'] = 'Booléen attendu.';
            }

            if ($errors !== []) {
                return $this->invalidInput(new InvalidInputException($errors));
            }

            $parameters = ['limit' => $limit, 'only_unqualified' => $onlyUnqualified];
        }

        $run = $this->module->start($type, $parameters);

        return $run === null
            ? $this->error(['message' => 'Une tâche de ce type est déjà en attente ou en cours.'], JsonResponse::HTTP_CONFLICT)
            : $this->success(['message' => 'Tâche mise en attente.', 'run' => Presenter::run($run)], JsonResponse::HTTP_ACCEPTED);
    }
}
