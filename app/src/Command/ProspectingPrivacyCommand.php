<?php

declare(strict_types=1);

namespace App\Command;

use App\Prospecting\Contact\ContactPrivacy;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Disponible même module désactivé : les droits des personnes ne dépendent pas d'un interrupteur. */
#[AsCommand(
    name: 'app:prospecting:privacy',
    description: 'Contacts : export, effacement, opposition, purge, oubli d\'un établissement.',
)]
final class ProspectingPrivacyCommand extends Command
{
    private const array ACTIONS = ['export', 'erase', 'oppose', 'purge', 'forget-company'];

    public function __construct(private readonly ContactPrivacy $privacy)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, implode(', ', self::ACTIONS))
            ->addArgument('subject', InputArgument::OPTIONAL, 'Adresse email, ou SIRET pour forget-company')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Purge : conservation en jours', '365')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Purge : compter sans effacer')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Ne pas demander de confirmation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $action = (string) $input->getArgument('action');
        $subject = trim((string) $input->getArgument('subject'));

        if (!in_array($action, self::ACTIONS, true)) {
            $io->error('Action inconnue. Acceptées : ' . implode(', ', self::ACTIONS) . '.');

            return Command::INVALID;
        }

        if ($action === 'purge') {
            return $this->purge($input, $io);
        }

        $valid = $action === 'forget-company' ? preg_match('/^\d{14}$/', $subject) === 1 : str_contains($subject, '@');
        if (!$valid) {
            $io->error($action === 'forget-company' ? 'SIRET à 14 chiffres attendu.' : 'Adresse email attendue.');

            return Command::INVALID;
        }

        if ($action === 'export') {
            $output->writeln((string) json_encode($this->privacy->export($subject), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        if (!$this->confirmed($input, $io, 'Effacement définitif. Continuer ?')) {
            return Command::FAILURE;
        }

        if ($action === 'forget-company') {
            $found = $this->privacy->forgetEstablishment($subject);
            $io->success(($found ? 'Établissement et contacts effacés.' : 'Établissement absent.') . ' Il ne sera plus importé.');

            return Command::SUCCESS;
        }

        $count = $action === 'oppose' ? $this->privacy->opposeEmail($subject) : $this->privacy->erase($subject);
        $io->success(sprintf('%d fiche(s) effacée(s).%s', $count, $action === 'oppose' ? ' Cette adresse ne pourra plus être ajoutée.' : ''));
        $io->note('Les notes d\'entreprise ne sont pas modifiées : « export » signale celles qui citent une adresse.');

        return Command::SUCCESS;
    }

    private function purge(InputInterface $input, SymfonyStyle $io): int
    {
        $days = filter_var($input->getOption('days'), FILTER_VALIDATE_INT);
        if (!is_int($days) || $days < 30) {
            $io->error('--days : entier d\'au moins 30.');

            return Command::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        if (!$dryRun && !$this->confirmed($input, $io, sprintf('Effacer les contacts inchangés depuis %d jours ?', $days))) {
            return Command::FAILURE;
        }

        $count = $this->privacy->purge($days, $dryRun);
        $io->success(sprintf('%d contact(s) %s.', $count, $dryRun ? 'seraient effacés' : 'effacés'));

        return Command::SUCCESS;
    }

    private function confirmed(InputInterface $input, SymfonyStyle $io, string $question): bool
    {
        if ((bool) $input->getOption('force') || $io->confirm($question, false)) {
            return true;
        }

        $io->warning('Rien n\'a été effacé (--force pour ne pas demander).');

        return false;
    }
}
