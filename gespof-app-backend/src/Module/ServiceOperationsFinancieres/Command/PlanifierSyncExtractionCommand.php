<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Service\ExtractionSyncService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Cron : met en file les syncs Oracle périmées pour la période SROT ouverte.
 *
 * Exemple (toutes les 30 min) :
 *   php bin/console sof:extraction:planifier-sync
 * Worker :
 *   php bin/console messenger:consume async -vv --time-limit=1800
 */
#[AsCommand(
    name: 'sof:extraction:planifier-sync',
    description: 'Planifie la sync Oracle en fond (période ouverte, presets métier)',
)]
final class PlanifierSyncExtractionCommand extends Command
{
    public function __construct(
        private readonly ExtractionSyncService $syncService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('periode', null, InputOption::VALUE_REQUIRED, 'ID période SROT (défaut : courante)')
            ->addOption('forcer', null, InputOption::VALUE_NONE, 'Ignore la fraîcheur et re-sync tout');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $periodeOpt = $input->getOption('periode');
        $periodeId = is_numeric($periodeOpt) ? (int) $periodeOpt : null;
        $forcer = (bool) $input->getOption('forcer');

        $res = $this->syncService->planifier($periodeId, $forcer);

        $io->title('SOF — Planification sync Oracle');
        $io->definitionList(
            ['Période' => (string) ($res['periode_id'] ?? '—')],
            ['Plage' => isset($res['plage'])
                ? sprintf('%s → %s', $res['plage']['debut'], $res['plage']['fin'])
                : '—'],
            ['Intervalle config' => $this->syncService->syncIntervalMinutes().' min'],
            ['Dispatches' => (string) ($res['dispatches'] ?? 0)],
            ['Message' => (string) ($res['message'] ?? '')],
        );
        if (($res['presets'] ?? []) !== []) {
            $io->section('Preset(s) mis en file');
            $io->listing($res['presets']);
        }
        if (($res['differes'] ?? []) !== []) {
            $io->section('Reportés au prochain passage cron');
            $io->listing($res['differes']);
        }
        $io->note(
            'Lancer le worker : php bin/console messenger:consume async -vv --time-limit=1800',
        );

        return Command::SUCCESS;
    }
}
