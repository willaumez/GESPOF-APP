<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Service\RapExtractionsApercuService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'sof:rap:tester-extractions',
    description: 'Lecture Oracle directe XRAV / CDEL (Situation des RAP, sans lots).',
)]
final class TesterRapExtractionsCommand extends Command
{
    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly RapExtractionsApercuService $apercuService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('debut', null, InputOption::VALUE_REQUIRED, 'AAAA-MM-JJ', '2022-05-01')
            ->addOption('fin', null, InputOption::VALUE_REQUIRED, 'AAAA-MM-JJ', '2022-05-31')
            ->addOption('diag', null, InputOption::VALUE_NONE, 'Aperçu live (défaut)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        set_time_limit(0);

        $debut = (string) $input->getOption('debut');
        $fin = (string) $input->getOption('fin');
        $finDt = new \DateTimeImmutable($fin);
        $periode = $this->periodeRepository->trouver((int) $finDt->format('Y'), (int) $finDt->format('n'));
        if ($periode === null) {
            $output->writeln('<error>Période introuvable.</error>');

            return Command::FAILURE;
        }
        $pid = (int) $periode->getId();
        $plage = new PlageDates(new \DateTimeImmutable($debut), $finDt, $periode);
        $output->writeln(sprintf('Période #%d · %s → %s (Oracle live)', $pid, $debut, $fin));

        $bop = $this->apercuService->apercuBop($pid, 1, 5, $plage);
        $cdel = $this->apercuService->apercuCdel($pid, 1, 5, $plage);
        $output->writeln(sprintf(
            '  apercuBop nombre=%s total_rap=%s msg=%s',
            $bop['nombre'] ?? 0,
            $bop['kpis']['total_rap'] ?? '?',
            $bop['message'] ?? '',
        ));
        $output->writeln(sprintf(
            '  apercuCdel nombre=%s total_rap=%s msg=%s',
            $cdel['nombre'] ?? 0,
            $cdel['kpis']['total_rap'] ?? '?',
            $cdel['message'] ?? '',
        ));

        return Command::SUCCESS;
    }
}
