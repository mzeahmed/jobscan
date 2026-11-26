<?php

declare(strict_types=1);

namespace App\Tests\Integration\Prospecting;

use App\Entity\Company;
use Psr\Log\NullLogger;
use App\Prospecting\RunQueue;
use App\Prospecting\ScanTask;
use App\Entity\ProspectingRun;
use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use App\Prospecting\CompanyStatus;
use Doctrine\ORM\Tools\SchemaTool;
use App\Repository\CompanyRepository;
use App\Tests\Support\SireneFixtures;
use App\Prospecting\Sirene\GeoApiClient;
use App\Prospecting\Sirene\SireneClient;
use Doctrine\ORM\EntityManagerInterface;
use App\Prospecting\Contact\ContactPrivacy;
use App\Repository\ProspectingRunRepository;
use App\Prospecting\Sirene\EstablishmentMapper;
use Symfony\Component\HttpClient\MockHttpClient;
use App\Prospecting\Config\ProspectingSettingsLoader;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ScanTaskTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private string $directory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $schema = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);

        $this->directory = sys_get_temp_dir() . '/jobscan-scan-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0o700);
        file_put_contents($this->directory . '/prospecting.yaml', <<<'YAML'
            search: {point_reference: Marseille, departments: ["13"], include_town_halls: false, include_associations: false}
            templates: {subject: "x", body: "y"}
            YAML);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory . '/prospecting.yaml');
        rmdir($this->directory);
        parent::tearDown();
    }

    /** @param MockResponse|null $sirene réponse de Sirene (par défaut : une page de deux établissements) */
    private function scan(?MockResponse $sirene = null, string $key = 'cle'): ProspectingRun
    {
        $commune = (string) json_encode([['code' => '13055', 'nom' => 'Marseille', 'centre' => ['coordinates' => [5.4, 43.3]]]]);
        $page = (string) json_encode(['header' => ['total' => 3], 'etablissements' => [
            SireneFixtures::establishment('12345678900012', 'Alpha'),
            SireneFixtures::establishment('98765432100011', 'Bêta'),
            SireneFixtures::establishment('12345678900012', 'Alpha'),
        ]]);

        $task = new ScanTask(
            new ProspectingSettingsLoader($this->directory),
            new GeoApiClient(new MockHttpClient([new MockResponse($commune), new MockResponse($commune)])),
            new SireneClient(new MockHttpClient($sirene ?? new MockResponse($page)), $key, 0, 0),
            new EstablishmentMapper(),
            self::getContainer()->get(CompanyRepository::class),
            $this->entityManager,
            self::getContainer()->get(ContactPrivacy::class),
        );
        $queue = self::getContainer()->get(RunQueue::class);
        $id = (int) $queue->enqueue(ScanTask::TYPE)->getId();
        new RunWorker([$task], $queue, self::getContainer()->get(ProspectingRunRepository::class), new NullLogger())->runNext();

        $this->entityManager->clear();
        $run = $this->entityManager->find(ProspectingRun::class, $id);
        self::assertNotNull($run);

        return $run;
    }

    private function companies(): CompanyRepository
    {
        return self::getContainer()->get(CompanyRepository::class);
    }

    public function testAScanCreatesCompaniesOnceBySiretAndKeepsYourNotesOnTheNextOne(): void
    {
        $run = $this->scan();

        self::assertSame(RunStatus::Done, $run->getStatus(), (string) $run->getError());
        self::assertSame(2, $run->getResult()['added'] ?? null);
        self::assertSame([1, 1], [$run->getProcessedCount(), $run->getTotalCount()]);

        $company = $this->companies()->findOneBy(['siret' => '12345678900012']);
        self::assertInstanceOf(Company::class, $company);
        $company->annotate(CompanyStatus::Ready, null, 'à rappeler', new \DateTimeImmutable());
        $this->entityManager->flush();

        $again = $this->scan();

        self::assertSame(0, $again->getResult()['added'] ?? null);
        self::assertSame(2, $this->companies()->count([]));
        self::assertSame('à rappeler', $this->companies()->findOneBy(['siret' => '12345678900012'])?->getNotes());
    }

    public function testOnlyTheHeadOfficeOfACommuneIsKept(): void
    {
        $commune = static function (string $siret, bool $headquarters): array {
            $record = SireneFixtures::establishment($siret, 'COMMUNE DE TEST');
            $record['uniteLegale']['categorieJuridiqueUniteLegale'] = '7210';
            $record['etablissementSiege'] = $headquarters;

            return $record;
        };

        $run = $this->scan(new MockResponse((string) json_encode(['header' => ['total' => 2], 'etablissements' => [
            $commune('21130055300016', true),
            $commune('21130055300024', false),
        ]])));

        self::assertSame(1, $run->getResult()['added'] ?? null);
        self::assertSame(['21130055300016'], array_map(static fn (Company $c): string => $c->getSiret(), $this->companies()->findAll()));
    }

    public function testAForgottenEstablishmentIsNeverImportedAgain(): void
    {
        $this->scan();
        self::getContainer()->get(ContactPrivacy::class)->forgetEstablishment('12345678900012');

        $again = $this->scan();

        self::assertSame(0, $again->getResult()['added'] ?? null);
        self::assertNull($this->companies()->findOneBy(['siret' => '12345678900012']));
    }

    public function testAnApiErrorIsRecordedInReadableWords(): void
    {
        $run = $this->scan(new MockResponse('', ['http_code' => 401]));

        self::assertSame(RunStatus::Failed, $run->getStatus());
        self::assertStringContainsString('INSEE_TOKEN', (string) $run->getError());
    }

    public function testAMissingKeyOrMissingSettingsFailWithoutCallingSirene(): void
    {
        self::assertStringContainsString('INSEE_TOKEN', (string) $this->scan(key: '')->getError());

        unlink($this->directory . '/prospecting.yaml');
        self::assertStringContainsString('prospecting.yaml', (string) $this->scan()->getError());
    }
}
