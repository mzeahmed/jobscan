<?php

declare(strict_types=1);

namespace App\Prospecting;

use App\Entity\Company;
use App\Repository\CompanyRepository;
use App\Prospecting\Sirene\GeoApiClient;
use App\Prospecting\Sirene\SireneClient;
use Doctrine\ORM\EntityManagerInterface;
use App\Prospecting\Contact\ContactPrivacy;
use App\Prospecting\Sirene\SireneException;
use App\Prospecting\Sirene\SireneReference;
use App\Prospecting\Sirene\EstablishmentMapper;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingSettingsLoader;

/**
 * Scan Sirene : les communes du rayon, puis les établissements actifs par lots (codes NAF, mairies, associations
 * employeuses). D'une commune, seul le siège est gardé. Chaque page est enregistrée aussitôt ; un SIRET déjà connu n'est ni dupliqué ni modifié.
 */
final readonly class ScanTask implements TaskInterface
{
    public const string TYPE = 'scan';

    private const int COMMUNES_PER_QUERY = 40;
    private const int NAF_PER_QUERY = 20;

    public function __construct(
        private ProspectingSettingsLoader $settings,
        private GeoApiClient $geo,
        private SireneClient $sirene,
        private EstablishmentMapper $mapper,
        private CompanyRepository $companies,
        private EntityManagerInterface $entityManager,
        private ContactPrivacy $privacy,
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

            if (!$this->sirene->isConfigured()) {
                throw new TaskFailedException('INSEE_TOKEN n\'est pas configuré : Sirene ne peut pas être interrogé.');
            }

            $communes = $this->geo->communesWithinRadius($settings->pointReference, $settings->radiusKm, $settings->departments);
            if ($communes === []) {
                throw new TaskFailedException('Aucune commune dans ce rayon : vérifiez radius_km et departments.');
            }

            // Les codes commune numériques deviennent des clés entières en PHP.
            $batches = array_chunk(array_map(strval(...), array_keys($communes)), self::COMMUNES_PER_QUERY);
            $queries = [];
            foreach (array_chunk($settings->nafCodes ?: array_keys(SireneReference::DEFAULT_NAF_CODES), self::NAF_PER_QUERY) as $naf) {
                $queries[] = [static fn (array $c): string => SireneClient::nafQuery($naf, $c), null];
            }

            if ($settings->includeTownHalls) {
                $categories = array_map(strval(...), array_keys(SireneReference::TOWN_HALL_CATEGORIES));
                $queries[] = [static fn (array $c): string => SireneClient::categoryQuery($categories, $c), CompanyNature::TownHall];
            }

            if ($settings->includeAssociations) {
                $categories = array_map(strval(...), array_keys(SireneReference::ASSOCIATION_CATEGORIES));
                $queries[] = [static fn (array $c): string => SireneClient::categoryQuery($categories, $c, true), CompanyNature::Association];
            }

            $total = count($queries) * count($batches);
            $done = 0;
            $added = ['company' => 0, 'town_hall' => 0, 'association' => 0];
            $rejected = 0;
            $progress->report(0, $total);

            foreach ($queries as [$query, $nature]) {
                foreach ($batches as $batch) {
                    $rejected += $this->sirene->search($query, $batch, function (array $page) use ($communes, $nature, &$added, $progress, &$done, $total): void {
                        foreach ($this->store($page, $communes, $nature) as $company) {
                            ++$added[$company->getNature()->value];
                        }

                        // Signe de vie à chaque page : un lot peut en compter beaucoup.
                        $progress->report($done, $total);
                    });
                    $progress->report(++$done, $total);
                }
            }

            return [
                'communes' => count($communes),
                'added' => array_sum($added),
                'added_town_halls' => $added['town_hall'],
                'added_associations' => $added['association'],
                'rejected_queries' => $rejected,
            ];
        } catch (InvalidSettingsException $e) {
            throw new TaskFailedException($e->getMessage(), previous: $e);
        } catch (SireneException $e) {
            throw $e->toTaskFailure();
        }
    }

    /**
     * Enregistre les nouveaux établissements d'une page, en une transaction courte.
     *
     * @param list<mixed> $page
     * @param array<string, array{name: string, lat: float, lon: float}> $communes
     *
     * @return list<Company>
     */
    private function store(array $page, array $communes, ?CompanyNature $nature): array
    {
        $mapped = [];
        foreach ($page as $establishment) {
            $item = $this->mapper->map($establishment, $communes, $nature);
            // Une commune a des dizaines d'établissements (écoles, crèches, cimetières) : seul son siège, la mairie, compte.
            if ($item !== null && ($item->nature !== CompanyNature::TownHall || $item->headquarters)) {
                $mapped[$item->siret] = $item;
            }
        }

        $sirets = array_map(static fn ($item): string => $item->siret, array_values($mapped));
        // Déjà connus, ou effacés à la demande de la personne : ni dupliqués, ni réimportés.
        foreach ([...$this->companies->knownSirets($sirets), ...$this->privacy->opposedEstablishments($sirets)] as $siret) {
            unset($mapped[$siret]);
        }

        $now = new \DateTimeImmutable();
        $created = [];
        foreach ($mapped as $item) {
            $this->entityManager->persist($created[] = Company::fromSirene($item, $now));
        }

        $this->entityManager->flush();
        $this->entityManager->clear();

        return $created;
    }
}
