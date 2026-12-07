<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageActualisationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'sof:page:actualiser',
    description: 'Exécute un job Actualiser page SOF (Oracle → métier → PG).',
)]
final class ActualiserPageCommand extends Command
{
    public function __construct(
        private readonly PageActualisationService $pageActualisationService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'ID sof_page_actualisation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (int) $input->getArgument('id');
        try {
            $this->pageActualisationService->executer($id);
            $output->writeln(sprintf('OK actualisation #%d', $id));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return Command::FAILURE;
        }
    }
}
