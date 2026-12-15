<?php

declare(strict_types=1);

namespace App\Tests\Integration\Prospecting;

use App\Entity\Company;
use Psr\Log\NullLogger;
use App\Prospecting\RunQueue;
use App\Entity\ProspectingRun;
use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use App\Prospecting\Travel\Origin;
use Doctrine\ORM\Tools\SchemaTool;
use App\Prospecting\Travel\Geocoder;
use App\Repository\CompanyRepository;
use App\Prospecting\Travel\DistanceTask;
use App\Prospecting\Travel\RoutePlanner;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ProspectingRunRepository;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Prospecting\Config\ProspectingSettingsLoader;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DistanceTaskTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private CompanyRepository $companies;
    private string $directory;
    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->companies = self::getContainer()->get(CompanyRepository::class);
        $schema = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);

        $this->directory = sys_get_temp_dir() . '/jobscan-travel-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
        $this->settings('1 rue du Départ, Marseille');
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/prospecting.yaml');
        rmdir($this->directory);
        parent::tearDown();
    }

    private function settings(string $origin): void
    {
        file_put_contents($this->directory . '/prospecting.yaml', "search: {point_reference: Marseille, departments: [\"13\"]}\ntemplates: {subject: x, body: y}\ntravel: {origin: \"{$origin}\"}\n");
    }

    private function originKey(): string
    {
        return Origin::key(new ProspectingSettingsLoader($this->directory)->load() ?? self::fail('réglages'));
    }

    private function company(string $siret, ?string $address, string $commune, CompanyStatus $status = CompanyStatus::ToContact): void
    {
        $company = new Company($siret, substr($siret, 0, 9), 'C' . $siret, CompanyNature::Company, new \DateTimeImmutable(), $address, '13001', $commune);
        $company->annotate($status, null, null, new \DateTimeImmutable());
        $this->entityManager->persist($company);
        $this->entityManager->flush();
    }

    private function run_(bool $routeDown = false, array $parameters = []): ProspectingRun
    {
        $geocoder = new Geocoder(new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requested[] = $url;
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $q = (string) $query['q'];
            // Les latitudes servent à distinguer les destinations dans la réponse d'itinéraire.
            $lat = match (true) {
                str_contains($q, 'Départ') => 43.0,
                str_contains($q, 'PROCHE') => 43.1,
                str_contains($q, 'LOIN') => 43.9,
                str_contains($q, 'INCONNUE') => null,
                default => 43.5,
            };
            $type = str_contains($q, 'RUE') || str_contains($q, 'Départ') ? 'housenumber' : 'municipality';

            return new MockResponse((string) json_encode(['features' => $lat === null ? [] : [['geometry' => ['coordinates' => [5.0, $lat]], 'properties' => ['score' => 0.9, 'type' => $type]]]]));
        }));
        $routes = new RoutePlanner(new MockHttpClient(static function (string $method, string $url) use ($routeDown): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $minutes = ((float) explode(',', (string) $query['end'])[1] - 43.0) * 100;

            return $routeDown ? new MockResponse('', ['http_code' => 503]) : new MockResponse((string) json_encode(['duration' => $minutes, 'distance' => $minutes]));
        }));

        $queue = self::getContainer()->get(RunQueue::class);
        $task = new DistanceTask(new ProspectingSettingsLoader($this->directory), $geocoder, $routes, $this->companies, $this->entityManager, 0);
        $id = (int) $queue->enqueue(DistanceTask::TYPE, $parameters)->getId();
        new RunWorker([$task], $queue, self::getContainer()->get(ProspectingRunRepository::class), new NullLogger())->runNext();
        $this->entityManager->clear();

        return $this->entityManager->find(ProspectingRun::class, $id) ?? self::fail('tâche');
    }

    /** @return list<string> */
    private function sorted(?int $max = null): array
    {
        $found = $this->companies->search([], 'distance', 1, 25, ['key' => $this->originKey(), 'max' => $max]);

        return array_map(static fn (Company $c): string => $c->getSiret(), $found['items']);
    }

    public function testCompaniesAreMeasuredOnceThenSortedAndFilteredByDrivingTime(): void
    {
        $this->company('11111111100011', 'RUE LOIN', 'Aix');
        $this->company('22222222200022', 'RUE PROCHE', 'Marseille');
        $this->company('33333333300033', null, 'INCONNUE');
        $this->company('44444444400044', null, 'Aubagne');
        $this->company('55555555500055', 'RUE PROCHE', 'Marseille', CompanyStatus::OutOfScope);

        $run = $this->run_();

        self::assertSame(RunStatus::Done, $run->getStatus(), (string) $run->getError());
        self::assertSame([4, 3, 1], [$run->getResult()['processed'] ?? null, $run->getResult()['located'] ?? null, $run->getResult()['unknown'] ?? null]);
        // Inconnu et hors périmètre en dernier : jamais comptés comme proches.
        self::assertSame(['22222222200022', '44444444400044', '11111111100011'], array_slice($this->sorted(), 0, 3));
        self::assertSame(['22222222200022'], $this->sorted(30));

        $approximate = $this->companies->findOneBy(['siret' => '44444444400044'])?->travelFrom($this->originKey());
        self::assertFalse($approximate['precise'] ?? true, 'Seule la commune est connue.');

        $this->requested = [];
        self::assertSame(0, $this->run_()->getResult()['processed'] ?? null, 'Rien n\'est recalculé.');
        self::assertSame(1, $this->run_(parameters: ['retry' => true])->getResult()['processed'] ?? null);
    }

    public function testChangingTheStartingPointHidesOldTimes(): void
    {
        $this->company('22222222200022', 'RUE PROCHE', 'Marseille');
        $this->run_();
        $this->settings('9 rue du Départ, Aix');

        self::assertSame([], $this->sorted(60));
        self::assertNull($this->companies->findOneBy(['siret' => '22222222200022'])?->travelFrom($this->originKey()));
        self::assertSame(1, $this->run_()->getResult()['processed'] ?? null);
    }

    public function testAServiceOutageIsReportedAndNothingIsMarkedAsUnfindable(): void
    {
        for ($i = 10; $i < 22; ++$i) {
            $this->company('1111111110' . $i . '11', 'RUE PROCHE', 'Marseille');
        }

        $run = $this->run_(routeDown: true);

        self::assertSame(RunStatus::Failed, $run->getStatus());
        self::assertStringContainsString('IGN', (string) $run->getError());
        self::assertStringNotContainsString('Départ', (string) $run->getError());
        self::assertCount(12, $this->companies->idsWithoutTravel($this->originKey(), false));
    }
}
