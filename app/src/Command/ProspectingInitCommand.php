<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use App\Prospecting\Config\ProspectingSettingsLoader;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:prospecting:init',
    description: 'Crée prospecting.yaml local depuis l\'exemple (sans jamais écraser).',
)]
final class ProspectingInitCommand extends Command
{
    public function __construct(
        private readonly ProspectingSettingsLoader $loader,
        private readonly string $examplesDirectory,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $target = $this->loader->path();

        if (is_file($target)) {
            $io->note(sprintf('%s existe déjà : non modifié.', ProspectingSettingsLoader::FILE));

            return Command::SUCCESS;
        }

        $directory = \dirname($target);
        if (!is_dir($directory) && !mkdir($directory, 0o700, true) && !is_dir($directory)) {
            $io->error(sprintf('Impossible de créer le dossier %s.', $directory));

            return Command::FAILURE;
        }

        if (!copy(rtrim($this->examplesDirectory, '/') . '/prospecting.example.yaml', $target)) {
            $io->error('Impossible de créer le fichier depuis l\'exemple.');

            return Command::FAILURE;
        }

        chmod($target, 0o600);
        $io->warning(sprintf('Valeurs d\'EXEMPLE à remplacer dans %s, puis : php bin/console app:prospecting:validate', $target));

        return Command::SUCCESS;
    }
}
