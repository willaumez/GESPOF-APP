<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\ExtractionSyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:extraction:planifier-sync',
    description: 'Désactivé — sync Oracle fond retirée (lecture lots seule)',
)]
final class PlanifierSyncExtractionCommand extends Command
{
    public function __construct()
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('periode', null, InputOption::VALUE_REQUIRED, 'ID période SROT (ignoré)')
            ->addOption('forcer', null, InputOption::VALUE_NONE, 'Ignoré');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->warning(ExtractionSyncService::MESSAGE_SYNC_DESACTIVEE);

        return Command::SUCCESS;
    }
}
