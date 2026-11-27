<?php

declare(strict_types=1);

namespace App\Command;

use App\Prospecting\RunStatus;
use App\Prospecting\RunWorker;
use App\Prospecting\ProspectingModule;
use App\Prospecting\Travel\DistanceTask;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\ProspectingRunRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:prospecting:distances',
    description: 'Calcule les trajets en voiture depuis votre point de départ (BAN puis IGN).',
)]
final class ProspectingDistancesCommand extends Command
{
    public function __construct(
        private readonly ProspectingModule $module,
        private readonly RunWorker $worker,
        private readonly ProspectingRunRepository $runs,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('retry', null, InputOption::VALUE_NONE, 'Reprend aussi les adresses ou trajets restés introuvables.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if (!$this->module->isEnabled()) {
            $io->error('Prospection désactivée : mettez PROSPECTING_ENABLED=true.');

            return Command::FAILURE;
        }

        $run = $this->module->start(DistanceTask::TYPE, ['retry' => (bool) $input->getOption('retry')]);
        if ($run === null) {
            $io->warning('Un calcul de trajets est déjà en attente ou en cours.');

            return Command::FAILURE;
        }

        $id = (int) $run->getId();
        $io->writeln('Calcul des trajets en cours (comptez quelques minutes pour un millier d\'entreprises)…');
        $outcome = $this->worker->runNext();

        if ($outcome === null || $outcome['id'] !== $id) {
            $io->note('Une autre tâche passe avant : le calcul reste en attente.');

            return Command::SUCCESS;
        }

        if ($outcome['status'] === RunStatus::Failed) {
            $io->error((string) $outcome['error']);

            return Command::FAILURE;
        }

        $this->entityManager->clear();
        $result = $this->runs->find($id)?->getResult() ?? [];
        $io->success(sprintf(
            '%d trajet(s) calculé(s), %d introuvable(s), %d à reprendre.',
            $result['located'] ?? 0,
            $result['unknown'] ?? 0,
            $result['remaining'] ?? 0,
        ));

        return Command::SUCCESS;
    }
}
