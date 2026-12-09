<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:extraction:purger-apercus',
    description: 'Purge les lots Oracle en mode aperçu de plus de 24 h (lot 18).',
)]
final class PurgerApercusExtractionCommand extends Command
{
    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('heures', null, InputOption::VALUE_REQUIRED, 'Âge minimum en heures', '24');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $heures = max(1, (int) $input->getOption('heures'));
        $avant = new \DateTimeImmutable(sprintf('-%d hours', $heures));
        $lots = $this->lotImportRepository->listerApercusExpires($avant);
        $n = 0;
        foreach ($lots as $lot) {
            $lot->setStatut(StatutLotImport::REMPLACE);
            ++$n;
        }
        if ($n > 0) {
            $this->em->flush();
        }
        $io->success(sprintf('%d lot(s) aperçu purgé(s) (>%d h).', $n, $heures));

        return Command::SUCCESS;
    }
}
