<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\CompanyRepository;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Marque « hors périmètre » les structures trop petites. Rien n'est supprimé, et une entreprise à laquelle vous avez
 * touché (statut, notes, site, contact, démarche) est laissée telle quelle. Un effectif inconnu n'écarte jamais.
 */
#[AsCommand(
    name: 'app:prospecting:clean',
    description: 'Marque hors périmètre les très petites structures non suivies (rien n\'est supprimé).',
)]
final class ProspectingCleanCommand extends Command
{
    public function __construct(private readonly CompanyRepository $companies)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Compter sans rien modifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $count = $this->companies->markTooSmall($dryRun, new \DateTimeImmutable());

        $io->success($dryRun
            ? sprintf('%d établissement(s) seraient marqués hors périmètre.', $count)
            : sprintf('%d établissement(s) marqué(s) hors périmètre. Rien n\'a été supprimé.', $count));

        return Command::SUCCESS;
    }
}
