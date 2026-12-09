<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purge complète sof_lot_import et tables lignes associées (post migration Oracle live).
 */
#[AsCommand(
    name: 'sof:lots:purger',
    description: 'Purge sof_lot_import et tables lignes (Oracle live / dépôt Excel hors lots).',
)]
final class PurgerLotsImportCommand extends Command
{
    /** @var list<string> */
    private const TABLES_LIGNES = [
        'sof_extraction_element',
        'sof_extraction_lancement',
        'sof_tva_rapprochement',
        'sof_ig_operation',
        'sof_ig_deversement',
        'sof_dc_reglement',
        'sof_dc_mandat',
        'sof_dc_rap_ligne',
        'sof_dc_cdel',
        'sof_dc_ordonnance_visee',
        'sof_recap_beac',
        'sof_correspondant_mouvement',
        'sof_balance_ligne',
        'sof_anomalie_import',
        'sof_lot_import',
    ];

    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les volumes sans supprimer')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Exécute sans confirmation');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $force = (bool) $input->getOption('force');

        $counts = [];
        foreach (self::TABLES_LIGNES as $table) {
            try {
                $counts[$table] = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM {$table}");
            } catch (\Throwable) {
                $counts[$table] = -1;
            }
        }

        $io->table(['Table', 'Lignes'], array_map(
            static fn (string $k, int $v): array => [$k, $v < 0 ? 'n/a' : (string) $v],
            array_keys($counts),
            array_values($counts),
        ));

        if ($dryRun) {
            $io->note('Dry-run : aucune suppression.');

            return Command::SUCCESS;
        }

        if (!$force && !$io->confirm('Purger tous les lots et lignes listés ?', false)) {
            $io->warning('Annulé.');

            return Command::SUCCESS;
        }

        $this->connection->beginTransaction();
        try {
            foreach (self::TABLES_LIGNES as $table) {
                if (($counts[$table] ?? -1) < 0) {
                    continue;
                }
                $this->connection->executeStatement("DELETE FROM {$table}");
            }
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            $io->error('Purge échouée : '.$e->getMessage());

            return Command::FAILURE;
        }

        $io->success('Lots / lignes purgés — affichage = Oracle live + dépôt Excel temporaire.');

        return Command::SUCCESS;
    }
}
