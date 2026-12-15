<?php

declare(strict_types=1);

namespace App\Command;

use App\Prospecting\PingTask;
use App\Prospecting\RunQueue;
use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Lancée chaque minute par cron : muette quand il n'y a rien à faire. */
#[AsCommand(
    name: 'app:prospecting:work',
    description: 'Exécute la plus ancienne tâche de prospection en attente.',
)]
final class ProspectingWorkCommand extends Command
{
    public function __construct(
        private readonly RunWorker $worker,
        private readonly RunQueue $queue,
        private readonly bool $enabled,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('ping', null, InputOption::VALUE_NONE, 'Ajoute d\'abord une tâche sans effet, pour vérifier le fonctionnement.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->enabled) {
            $io->writeln('Prospection désactivée (PROSPECTING_ENABLED).', OutputInterface::VERBOSITY_VERBOSE);

            return Command::SUCCESS;
        }

        if ((bool) $input->getOption('ping')) {
            $this->queue->enqueue(PingTask::TYPE);
        }

        $outcome = $this->worker->runNext();
        if ($outcome === null) {
            $io->writeln('Aucune tâche à exécuter.', OutputInterface::VERBOSITY_VERBOSE);

            return Command::SUCCESS;
        }

        if ($outcome['status'] === RunStatus::Failed) {
            $io->error(sprintf('Tâche %d (%s) en échec : %s', $outcome['id'], $outcome['type'], $outcome['error']));

            return Command::FAILURE;
        }

        $io->success(sprintf('Tâche %d (%s) terminée.', $outcome['id'], $outcome['type']));

        return Command::SUCCESS;
    }
}
