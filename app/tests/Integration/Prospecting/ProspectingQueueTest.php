<?php

declare(strict_types=1);

namespace App\Tests\Integration\Prospecting;

use Psr\Log\NullLogger;
use App\Prospecting\PingTask;
use App\Prospecting\RunQueue;
use Doctrine\DBAL\Connection;
use App\Entity\ProspectingRun;
use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use Doctrine\DBAL\DriverManager;
use App\Prospecting\TaskInterface;
use Doctrine\ORM\Tools\SchemaTool;
use App\Prospecting\ProgressReporter;
use App\Prospecting\TaskFailedException;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ProspectingRunRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ProspectingQueueTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private RunQueue $queue;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-01-10 10:00:00');
        $this->boot('true');
    }

    protected function tearDown(): void
    {
        unset($_SERVER['PROSPECTING_ENABLED'], $_ENV['PROSPECTING_ENABLED']);
        parent::tearDown();
    }

    private function boot(string $enabled): void
    {
        self::ensureKernelShutdown();
        $_SERVER['PROSPECTING_ENABLED'] = $_ENV['PROSPECTING_ENABLED'] = $enabled;
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->queue = self::getContainer()->get(RunQueue::class);
        $schema = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);
    }

    private function reload(int $id): ProspectingRun
    {
        $this->entityManager->clear();
        $run = $this->entityManager->find(ProspectingRun::class, $id);
        self::assertNotNull($run);

        return $run;
    }

    private function worker(TaskInterface ...$tasks): RunWorker
    {
        return new RunWorker($tasks, $this->queue, self::getContainer()->get(ProspectingRunRepository::class), new NullLogger());
    }

    private function task(\Closure $run): TaskInterface
    {
        return new readonly class ($run) implements TaskInterface {
            public function __construct(private \Closure $callback)
            {
            }

            public function type(): string
            {
                return 'test';
            }

            public function run(array $parameters, ProgressReporter $progress): array
            {
                return ($this->callback)($parameters, $progress);
            }
        };
    }

    public function testAQueuedTaskGoesToDoneWithItsProgressAndResult(): void
    {
        $id = (int) $this->queue->enqueue('test', ['zone' => 'x'], $this->now)->getId();

        $this->worker($this->task(static function (array $parameters, ProgressReporter $progress): array {
            $progress->report(2, 3);

            return ['seen' => $parameters['zone']];
        }))->runNext($this->now);

        $run = $this->reload($id);
        self::assertSame(RunStatus::Done, $run->getStatus());
        self::assertSame([2, 3], [$run->getProcessedCount(), $run->getTotalCount()]);
        self::assertSame(['seen' => 'x'], $run->getResult());
        self::assertNotNull($run->getFinishedAt());
    }

    public function testTwoConnectionsCannotQueueTheSameTypeTwice(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'jobscan-queue-');
        self::assertIsString($file);
        $connect = static fn (): Connection => DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $file]);
        $first = $connect();
        $second = $connect();

        try {
            foreach (new SchemaTool($this->entityManager)->getCreateSchemaSql([$this->entityManager->getClassMetadata(ProspectingRun::class)]) as $sql) {
                $first->executeStatement($sql);
            }

            $a = new RunQueue($this->entityManager, $first);
            $b = new RunQueue($this->entityManager, $second);

            $id = $a->enqueueIfIdle('scan', now: $this->now);
            self::assertNotNull($id);
            self::assertNull($b->enqueueIfIdle('scan', now: $this->now), 'Déjà en attente.');
            self::assertNotNull($b->enqueueIfIdle('distances', now: $this->now), 'Un autre type reste possible.');

            self::assertSame($id, $a->claimNext($this->now));
            self::assertNull($b->enqueueIfIdle('scan', now: $this->now), 'Déjà en cours.');
            $a->complete($id, [], $this->now);
            self::assertNotNull($b->enqueueIfIdle('scan', now: $this->now), 'Terminée : on peut relancer.');
        } finally {
            $first->close();
            $second->close();
            unlink($file);
        }
    }

    public function testASecondWorkerNeitherRepeatsNorOverlapsARunningTask(): void
    {
        $first = (int) $this->queue->enqueue('test', now: $this->now)->getId();
        $this->queue->enqueue('test', now: $this->now);

        self::assertSame($first, $this->queue->claimNext($this->now));
        self::assertNull($this->queue->claimNext($this->now), 'Une seule tâche à la fois.');
    }

    public function testASilentTaskIsDeclaredInterruptedAndUnblocksTheQueue(): void
    {
        $stuck = (int) $this->queue->enqueue('test', now: $this->now)->getId();
        $this->queue->claimNext($this->now);
        $this->queue->enqueue('test', now: $this->now);

        self::assertNull($this->worker()->runNext($this->now->modify('+10 minutes')), 'Encore dans le délai.');
        $outcome = $this->worker($this->task(static fn (): array => []))->runNext($this->now->modify('+16 minutes'));

        self::assertSame(RunStatus::Failed, $this->reload($stuck)->getStatus());
        self::assertSame(RunStatus::Done, $outcome['status'] ?? null);
    }

    public function testAKnownFailureKeepsItsMessageButAnUnexpectedOneIsHidden(): void
    {
        $known = (int) $this->queue->enqueue('test', now: $this->now)->getId();
        $this->worker($this->task(static fn (): never => throw new TaskFailedException('API indisponible.')))->runNext($this->now);
        self::assertSame('API indisponible.', $this->reload($known)->getError());

        $unexpected = (int) $this->queue->enqueue('test', now: $this->now)->getId();
        $this->worker($this->task(static fn (): never => throw new \RuntimeException('token=SECRET')))->runNext($this->now);

        $run = $this->reload($unexpected);
        self::assertSame(RunStatus::Failed, $run->getStatus());
        self::assertStringNotContainsString('SECRET', (string) $run->getError());
    }

    public function testAnUnknownTypeFails(): void
    {
        $id = (int) $this->queue->enqueue('inconnu', now: $this->now)->getId();

        $this->worker(new PingTask())->runNext($this->now);

        self::assertSame(RunStatus::Failed, $this->reload($id)->getStatus());
    }

    public function testTheCommandRunsAPingAndStaysQuietWhenIdle(): void
    {
        $tester = new CommandTester(new Application(self::$kernel)->find('app:prospecting:work'));

        self::assertSame(Command::SUCCESS, $tester->execute(['--ping' => true]));
        self::assertStringContainsString('terminée', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame('', trim($tester->getDisplay()));
    }

    public function testNothingRunsWhenProspectingIsDisabled(): void
    {
        $this->boot('false');
        $id = (int) $this->queue->enqueue(PingTask::TYPE, now: $this->now)->getId();
        $tester = new CommandTester(new Application(self::$kernel)->find('app:prospecting:work'));

        self::assertSame(Command::SUCCESS, $tester->execute(['--ping' => true]));

        self::assertSame(RunStatus::Queued, $this->reload($id)->getStatus());
        self::assertSame(1, $this->entityManager->getRepository(ProspectingRun::class)->count([]));
    }
}
