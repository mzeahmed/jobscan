<?php

declare(strict_types=1);

namespace App\Prospecting\Travel;

use App\Entity\Company;
use App\Prospecting\TaskInterface;
use App\Prospecting\ProgressReporter;
use App\Repository\CompanyRepository;
use App\Prospecting\TaskFailedException;
use Doctrine\ORM\EntityManagerInterface;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingSettingsLoader;

/**
 * Situe chaque entreprise et calcule le trajet depuis votre point de départ. Ne traite que ce qui manque pour ce
 * départ ; les entreprises hors périmètre sont laissées. `retry` reprend aussi les échecs.
 */
final readonly class DistanceTask implements TaskInterface
{
    public const string TYPE = 'distances';

    private const int BATCH = 25;
    /** Au-delà, le service est considéré en panne : inutile d'insister sur un millier d'entreprises. */
    private const int MAX_CONSECUTIVE_ERRORS = 10;

    public function __construct(
        private ProspectingSettingsLoader $settings,
        private Geocoder $geocoder,
        private RoutePlanner $routes,
        private CompanyRepository $companies,
        private EntityManagerInterface $entityManager,
        /** L'IGN limite l'itinéraire à 5 appels par seconde. */
        private float $pauseSeconds = 0.25,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function run(array $parameters, ProgressReporter $progress): array
    {
        try {
            $settings = $this->settings->load() ?? throw new TaskFailedException('prospecting.yaml est absent : lancez app:prospecting:init.');
            $origin = $this->geocoder->locate(Origin::address($settings))
                ?? throw new TaskFailedException('Point de départ introuvable : précisez travel.origin dans prospecting.yaml.');
        } catch (InvalidSettingsException | TravelException $e) {
            throw new TaskFailedException($e->getMessage(), previous: $e);
        }

        $key = Origin::key($settings);
        $ids = $this->companies->idsWithoutTravel($key, ($parameters['retry'] ?? false) === true);
        $total = count($ids);
        $done = 0;
        $located = 0;
        $unknown = 0;
        $errors = 0;
        $progress->report(0, $total);

        foreach (array_chunk($ids, self::BATCH) as $batch) {
            foreach ($this->companies->findBy(['id' => $batch]) as $company) {
                try {
                    [$point, $route] = $this->measure($company, $origin);
                    $company->recordTravel($point, $route, $key, new \DateTimeImmutable());
                    $route === null ? ++$unknown : ++$located;
                    $errors = 0;
                } catch (TravelException $e) {
                    // Rien n'est noté : la prochaine exécution réessaiera.
                    if (++$errors >= self::MAX_CONSECUTIVE_ERRORS) {
                        $this->entityManager->flush();

                        throw new TaskFailedException($e->getMessage() . ' Reprenez plus tard : le calcul repartira où il s\'est arrêté.', previous: $e);
                    }
                }

                $progress->report(++$done, $total);
                if ($this->pauseSeconds > 0) {
                    usleep((int) ($this->pauseSeconds * 1_000_000));
                }
            }

            $this->entityManager->flush();
            $this->entityManager->clear();
        }

        return ['processed' => $done, 'located' => $located, 'unknown' => $unknown, 'remaining' => $total - $located - $unknown];
    }

    /**
     * @return array{0: ?Point, 1: array{minutes: float, km: float}|null}
     *
     * @throws TravelException
     */
    private function measure(Company $company, Point $origin): array
    {
        $commune = (string) $company->getCommune();
        $point = $company->getAddress() === null ? null : $this->geocoder->locate($company->getAddress() . ' ' . $commune, $company->getPostalCode());
        // Repli sur la commune, signalé comme approximatif.
        if ($point === null && $commune !== '') {
            $found = $this->geocoder->locate($commune, $company->getPostalCode());
            $point = $found === null ? null : new Point($found->lat, $found->lon, false);
        }

        return [$point, $point === null ? null : $this->routes->route($origin, $point)];
    }
}
