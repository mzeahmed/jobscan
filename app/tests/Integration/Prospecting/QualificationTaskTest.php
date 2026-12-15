<?php

declare(strict_types=1);

namespace App\Tests\Integration\Prospecting;

use App\Entity\Company;
use Psr\Log\NullLogger;
use App\Prospecting\RunQueue;
use Doctrine\DBAL\Connection;
use App\Entity\ProspectingRun;
use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use App\Profile\ProfileRegistry;
use App\Prospecting\CompanyNature;
use App\Prospecting\CompanyStatus;
use App\Provider\CollectionPolicy;
use Doctrine\ORM\Tools\SchemaTool;
use App\Repository\CompanyRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ProspectingRunRepository;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Prospecting\Qualification\WebsiteInspector;
use App\Prospecting\Qualification\QualificationTask;
use App\Prospecting\Qualification\QualificationScorer;
use App\Prospecting\Qualification\QualificationService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Sites sur des adresses publiques littérales, réponses simulées : rien n'est appelé sur Internet. */
final class QualificationTaskTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    /** @var list<string> */
    private array $requested = [];

    /** Exécuté pendant la lecture d'un site, pour simuler une saisie concurrente. */
    private ?\Closure $during = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $schema = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);
    }

    private function company(int $n, ?string $website, CompanyStatus $status = CompanyStatus::ToContact): int
    {
        $siret = str_pad((string) $n, 14, '0', STR_PAD_LEFT);
        $company = new Company($siret, substr($siret, 0, 9), 'Société ' . $n, CompanyNature::Company, new \DateTimeImmutable());
        $company->annotate($status, $website, null, new \DateTimeImmutable());
        $this->entityManager->persist($company);
        $this->entityManager->flush();

        return (int) $company->getId();
    }

    private function find(int $id): Company
    {
        $this->entityManager->clear();
        $company = $this->entityManager->find(Company::class, $id);
        self::assertNotNull($company);

        return $company;
    }

    /** @param array<string, mixed> $parameters */
    private function execute(array $parameters = []): ProspectingRun
    {
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requested[] = $url;
            if ($this->during !== null) {
                ($this->during)($url);
            }

            return str_contains($url, '93.184.216.34')
                ? new MockResponse('<body>Notre équipe de développement.</body>', ['response_headers' => ['content-type: text/html']])
                : new MockResponse('', ['http_code' => 500]);
        });
        $container = self::getContainer();
        $companies = $container->get(CompanyRepository::class);
        $runs = $container->get(ProspectingRunRepository::class);
        $service = new QualificationService(new WebsiteInspector($http, new CollectionPolicy()), new QualificationScorer(), $container->get(ProfileRegistry::class), $this->entityManager, $container->get(Connection::class), ['php']);
        $queue = $container->get(RunQueue::class);
        $id = (int) $queue->enqueue(QualificationTask::TYPE, $parameters)->getId();
        // Comme un processus cron neuf : aucune entité déjà chargée.
        $this->entityManager->clear();
        new RunWorker([new QualificationTask($service, $companies, $runs, $this->entityManager, new NullLogger())], $queue, $runs, new NullLogger())->runNext();

        $this->entityManager->clear();
        $run = $runs->find($id);
        self::assertNotNull($run);

        return $run;
    }

    public function testOnlyKnownSitesAreQualifiedAndNothingIsInvented(): void
    {
        $readable = $this->company(1, 'https://93.184.216.34/');
        $this->company(2, null);
        $unreadable = $this->company(3, 'https://93.184.216.35/');
        $done = $this->company(4, 'https://93.184.216.34/quatre');
        $this->company(5, 'https://93.184.216.34/cinq', CompanyStatus::OutOfScope);
        $this->execute();
        $first = $this->find($done)->getQualifiedAt();
        $this->requested = [];

        $run = $this->execute();

        self::assertSame(RunStatus::Done, $run->getStatus());
        // Les deux succès ne sont pas retraités ; le site en panne est retenté.
        self::assertSame(['targets' => 1, 'evaluated' => 0, 'unreadable' => 1, 'skipped' => 0, 'errors' => 0, 'last_id' => $unreadable], $run->getResult());
        self::assertSame([1, 1], [$run->getProcessedCount(), $run->getTotalCount()]);
        self::assertSame(['https://93.184.216.35/'], $this->requested);
        self::assertNotNull($this->find($readable)->getQualificationScore());
        self::assertNull($this->find($unreadable)->getQualificationScore(), 'Illisible : non évaluée, pas zéro.');
        self::assertEquals($first, $this->find($done)->getQualifiedAt());
    }

    public function testTheNextRunStartsAfterThePreviousOneSoUnreadableSitesDoNotBlock(): void
    {
        $this->company(1, 'https://93.184.216.35/');
        $second = $this->company(2, 'https://93.184.216.34/');

        $this->execute(['limit' => 1]);
        self::assertNull($this->find($second)->getQualificationScore());
        $this->execute(['limit' => 1]);

        self::assertNotNull($this->find($second)->getQualificationScore());
    }

    public function testProgressAndHeartbeatAdvanceCompanyByCompany(): void
    {
        $this->company(1, 'https://93.184.216.34/un');
        $this->company(2, 'https://93.184.216.34/deux');
        $seen = [];
        $this->during = static function (string $url) use (&$seen): void {
            $row = self::getContainer()->get(Connection::class)->fetchAssociative('SELECT processed_count, total_count, heartbeat_at FROM prospecting_run');
            self::assertNotEmpty($row['heartbeat_at'] ?? null);
            $seen[] = [(int) $row['processed_count'], (int) $row['total_count']];
        };

        $run = $this->execute();

        $processed = array_column($seen, 0);
        $sorted = $processed;
        sort($sorted);
        self::assertSame($sorted, $processed);
        self::assertSame([0, 2], $seen[0]);
        self::assertSame(1, max($processed));
        self::assertSame(2, $run->getProcessedCount());
    }

    public function testAFailureKeepsThePreviousResult(): void
    {
        $id = $this->company(1, 'https://93.184.216.34/');
        $this->execute();
        $score = $this->find($id)->getQualificationScore();
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE company SET website = 'https://93.184.216.35/'");

        $run = $this->execute(['only_unqualified' => false]);

        self::assertSame(1, $run->getResult()['unreadable'] ?? null);
        self::assertSame($score, $this->find($id)->getQualificationScore());
    }

    public function testAWebsiteChangedDuringTheReadIsNeverScored(): void
    {
        $id = $this->company(1, 'https://93.184.216.34/');
        $this->during = static function (): void {
            self::getContainer()->get(Connection::class)->executeStatement("UPDATE company SET website = 'https://autre.example/'");
        };

        $run = $this->execute();

        self::assertSame(1, $run->getResult()['skipped'] ?? null);
        self::assertNull($this->find($id)->getQualificationScore());
    }
}
