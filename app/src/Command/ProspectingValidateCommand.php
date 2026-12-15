<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use App\Prospecting\Config\InvalidSettingsException;
use App\Prospecting\Config\ProspectingSettingsLoader;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:prospecting:validate',
    description: 'Contrôle prospecting.yaml sans afficher son contenu.',
)]
final class ProspectingValidateCommand extends Command
{
    public function __construct(private readonly ProspectingSettingsLoader $loader)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $settings = $this->loader->load();
        } catch (InvalidSettingsException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($settings === null) {
            $io->error(sprintf('%s est absent : lancez app:prospecting:init.', ProspectingSettingsLoader::FILE));

            return Command::FAILURE;
        }

        $io->success(sprintf('%s est valide.', ProspectingSettingsLoader::FILE));

        return Command::SUCCESS;
    }
}
