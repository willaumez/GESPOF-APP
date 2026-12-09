<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Service\RapExtractionsApercuService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Remplit le cache Oracle (worker parallèle) — preset live, aperçu RAP ou agrégats exécution.
 */
#[AsCommand(
    name: 'sof:oracle:lire-preset',
    description: 'Lecture Oracle d’un preset (cache) pour parallélisation multi-workers.',
)]
final class LirePresetOracleCommand extends Command
{
    private const EXEC_AGREG = [
        'exec-xrgv-tg',
        'exec-xrgv-mp',
        'exec-xlop-tg',
        'exec-xlop-mp',
    ];

    public function __construct(
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly RapExtractionsApercuService $rapApercu,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('preset', InputArgument::REQUIRED, 'Preset live, rap-bop / rap-cdel, ou exec-xrgv-tg|mp / exec-xlop-tg|mp')
            ->addOption('debut', null, InputOption::VALUE_REQUIRED, 'Date début Y-m-d')
            ->addOption('fin', null, InputOption::VALUE_REQUIRED, 'Date fin Y-m-d')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Invalider le cache')
            ->addOption('mode', null, InputOption::VALUE_REQUIRED, 'titre2 classeur|script (agrégats exécution)', 'classeur');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $preset = (string) $input->getArgument('preset');
        $debutStr = (string) $input->getOption('debut');
        $finStr = (string) $input->getOption('fin');
        $force = (bool) $input->getOption('force');

        if ($debutStr === '' || $finStr === '') {
            $output->writeln('<error>--debut et --fin requis (Y-m-d).</error>');

            return Command::FAILURE;
        }

        $debut = \DateTimeImmutable::createFromFormat('!Y-m-d', $debutStr);
        $fin = \DateTimeImmutable::createFromFormat('!Y-m-d', $finStr);
        if (!$debut instanceof \DateTimeImmutable || !$fin instanceof \DateTimeImmutable) {
            $output->writeln('<error>Dates invalides.</error>');

            return Command::FAILURE;
        }

        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '600');
        }

        try {
            if ($preset === 'rap-bop') {
                $n = \count($this->rapApercu->toutesLignesBop($debut, $fin, $force));
                $output->writeln(sprintf('OK rap-bop · %d lignes', $n));

                return Command::SUCCESS;
            }
            if ($preset === 'rap-cdel') {
                $n = \count($this->rapApercu->toutesLignesCdel(
                    (int) $fin->format('Y'),
                    $force,
                    new PlageDates($debut, $fin),
                ));
                $output->writeln(sprintf('OK rap-cdel · %d lignes', $n));

                return Command::SUCCESS;
            }

            if (\in_array($preset, self::EXEC_AGREG, true)) {
                $mode = (string) $input->getOption('mode') === 'script' ? 'script' : 'classeur';
                $debutFr = $debut->format('d/m/Y');
                $finFr = $fin->format('d/m/Y');
                $annee = (int) $fin->format('Y');
                $suffix = match ($preset) {
                    'exec-xrgv-tg' => 'tg',
                    'exec-xrgv-mp' => 'mp',
                    'exec-xlop-tg' => 'ot',
                    default => 'om',
                };
                $cle = sprintf(
                    'sof.ora.exec.agreg.%s.%s.%s.%s',
                    $debut->format('Ymd'),
                    $fin->format('Ymd'),
                    $mode,
                    $suffix,
                );
                $lignes = $this->oracleCache->obtenir(
                    $cle,
                    function () use ($preset, $debutFr, $finFr, $mode, $annee): array {
                        return match ($preset) {
                            'exec-xrgv-tg' => $this->scriptPoolSof->extraireExecutionXrgvAgregTitreGnat($debutFr, $finFr, $mode),
                            'exec-xrgv-mp' => $this->scriptPoolSof->extraireExecutionXrgvAgregMissionProg($debutFr, $finFr, $mode),
                            'exec-xlop-tg' => $this->scriptPoolSof->extraireExecutionXlopAgregTitreGnat($debutFr, $finFr, $annee),
                            default => $this->scriptPoolSof->extraireExecutionXlopAgregMissionProg($debutFr, $finFr, $annee),
                        };
                    },
                    $force,
                );
                $output->writeln(sprintf('OK %s · %d buckets', $preset, \count($lignes)));

                return Command::SUCCESS;
            }

            $plage = new PlageDates($debut, $fin);
            $data = $this->oracleLecture->lireToutes($preset, $plage, $force);
            $output->writeln(sprintf('OK %s · %d lignes', $preset, $data['nombre']));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln('<error>'.$e->getMessage().'</error>');

            return Command::FAILURE;
        }
    }
}
