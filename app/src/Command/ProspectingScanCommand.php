<?php

declare(strict_types=1);

namespace App\Command;

use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use App\Prospecting\ProspectingModule;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ProspectingRunRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:prospecting:scan',
    description: 'Lance un scan Sirene selon prospecting.yaml et l\'exécute aussitôt.',
)]
final class ProspectingScanCommand extends Command
{
    public function __construct(
        private readonly ProspectingModule $module,
        private readonly RunWorker $worker,
        private readonly ProspectingRunRepository $runs,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->module->isEnabled()) {
            $io->error('Prospection désactivée : mettez PROSPECTING_ENABLED=true.');

            return Command::FAILURE;
        }

        $run = $this->module->startScan();
        if ($run === null) {
            $io->warning('Un scan est déjà en attente ou en cours.');

            return Command::FAILURE;
        }

        $id = (int) $run->getId();
        $io->writeln('Scan en cours (la limite de l\'INSEE impose quelques secondes entre deux appels)…');
        $outcome = $this->worker->runNext();

        if ($outcome === null || $outcome['id'] !== $id) {
            $io->note('Une autre tâche passe avant : le scan reste en attente.');

            return Command::SUCCESS;
        }

        if ($outcome['status'] === RunStatus::Failed) {
            $io->error((string) $outcome['error']);

            return Command::FAILURE;
        }

        $this->entityManager->clear();
        $result = $this->runs->find($id)?->getResult() ?? [];
        $io->success(sprintf(
            '%d établissement(s) ajouté(s) dans %d commune(s).',
            $result['added'] ?? 0,
            $result['communes'] ?? 0,
        ));

        return Command::SUCCESS;
    }
}
