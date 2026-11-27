<?php

declare(strict_types=1);

namespace App\Command;

use App\Email\EmlReader;
use App\Email\LinkShapes;
use App\Email\EmailJobProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Montre ce que Jobscan tirerait d'emails d'alerte enregistrés en `.eml`. Rien n'est enregistré, aucun lien n'est suivi,
 * aucun réseau n'est utilisé.
 */
#[AsCommand(
    name: 'app:email:inspect',
    description: 'Analyse des emails d\'alerte enregistrés (.eml) sans rien enregistrer.',
)]
final class EmailInspectCommand extends Command
{
    public function __construct(
        private readonly EmlReader $reader,
        private readonly EmailJobProvider $provider,
        private readonly LinkShapes $shapes,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('path', InputArgument::REQUIRED, 'Un fichier .eml, ou un dossier qui en contient.')
            ->addOption('links', null, InputOption::VALUE_NONE, 'Montre aussi la forme des liens (identifiants masqués).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $path = (string) $input->getArgument('path');
        $files = is_dir($path) ? (glob(rtrim($path, '/') . '/*.{eml,EML}', GLOB_BRACE) ?: []) : [$path];

        if ($files === []) {
            $io->error('Aucun fichier .eml dans ce dossier.');

            return Command::FAILURE;
        }

        $problems = 0;
        foreach ($files as $number => $file) {
            $io->section(sprintf('Email %d : %s', $number + 1, OutputFormatterEscape::escape(basename($file))));

            try {
                $email = $this->reader->read($file);
                $parser = $this->provider->parserFor($email);
                $jobs = $parser?->parse($email) ?? [];
            } catch (\Exception $e) {
                $io->writeln('Illisible : ' . OutputFormatterEscape::escape($e->getMessage()));
                ++$problems;

                continue;
            }

            // Le domaine seul : l'adresse complète peut contenir un jeton propre au destinataire.
            $io->writeln(sprintf('Expéditeur : %s — plateforme : %s', OutputFormatterEscape::escape($email->senderDomain()), $parser?->platform() ?? 'non reconnue'));
            foreach ($jobs as $job) {
                $io->writeln(sprintf(' • %s', OutputFormatterEscape::escape($job->title)));
                $io->writeln(sprintf('   %s', OutputFormatterEscape::escape($job->url)));
            }

            $io->writeln(sprintf('%d offre(s) extraite(s).', count($jobs)));
            if ($jobs === []) {
                ++$problems;
            }

            if ($jobs === [] || (bool) $input->getOption('links')) {
                $io->writeln('Forme des liens (identifiants et paramètres masqués) :');
                foreach (array_slice($this->shapes->of($email), 0, 15, true) as $shape => $count) {
                    $io->writeln(sprintf('   %3d × %s', $count, OutputFormatterEscape::escape($shape)));
                }
            }
        }

        $io->note(sprintf('%d email(s), %d sans offre extraite. Comparez les titres avec l\'email : rien n\'a été enregistré.', count($files), $problems));

        return $problems === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
