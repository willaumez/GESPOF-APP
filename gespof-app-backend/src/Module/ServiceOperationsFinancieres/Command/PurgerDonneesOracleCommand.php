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
 * Supprime toutes les données issues d'extractions Oracle (lots mode oracle / défaut),
 * les lancements d'extraction et les agrégats dérivés (fléchage, montants mensuels, saisies auto).
 * Conserve les lots Excel explicites et le référentiel.
 */
#[AsCommand(
    name: 'sof:extraction:purger-oracle',
    description: 'Supprime toutes les données extraites d\'Oracle (lots, lignes, lancements, fléchage dérivé).',
)]
final class PurgerDonneesOracleCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Affiche les volumes sans supprimer')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Exécute sans confirmation interactive');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = (bool) $input->getOption('dry-run');
        $force = (bool) $input->getOption('force');

        $predicatOracle = "COALESCE(parametres->>'mode', 'oracle') <> 'excel'";

        $counts = [
            'lots_oracle' => (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM sof_lot_import WHERE {$predicatOracle}"
            ),
            'lots_excel' => (int) $this->connection->fetchOne(
                "SELECT COUNT(*) FROM sof_lot_import WHERE COALESCE(parametres->>'mode', 'oracle') = 'excel'"
            ),
            'ig_operation' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_ig_operation'),
            'dc_reglement' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_dc_reglement'),
            'dc_mandat' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_dc_mandat'),
            'recap_beac' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_recap_beac'),
            'extraction_lancement' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_extraction_lancement'),
            'extraction_element' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_extraction_element'),
            'ligne_flechee' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_ligne_flechee'),
            'montant_mensuel' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_montant_mensuel'),
            'montant_saisi' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_montant_saisi_compte'),
            'rapprochement' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM sof_rapprochement'),
        ];

        $io->table(['Table / périmètre', 'Lignes'], array_map(
            static fn (string $k, int $v): array => [$k, (string) $v],
            array_keys($counts),
            array_values($counts),
        ));

        if ($dryRun) {
            $io->note('Dry-run : aucune suppression.');

            return Command::SUCCESS;
        }

        if ($counts['lots_oracle'] === 0
            && $counts['extraction_lancement'] === 0
            && $counts['ligne_flechee'] === 0
            && $counts['montant_mensuel'] === 0
            && $counts['montant_saisi'] === 0
            && $counts['rapprochement'] === 0
        ) {
            $io->success('Aucune donnée Oracle à purger.');

            return Command::SUCCESS;
        }

        if (!$force && !$io->confirm(
            'Supprimer définitivement toutes les données extraites d\'Oracle (lots, lignes, fléchage dérivé) ?',
            false
        )) {
            $io->warning('Annulé.');

            return Command::SUCCESS;
        }

        $this->connection->beginTransaction();
        try {
            // Dérivés / synthèses liés aux extractions
            $nRapp = (int) $this->connection->executeStatement('DELETE FROM sof_rapprochement');
            $nLf = (int) $this->connection->executeStatement('DELETE FROM sof_ligne_flechee');
            $nMm = (int) $this->connection->executeStatement('DELETE FROM sof_montant_mensuel');
            $nSaisi = (int) $this->connection->executeStatement('DELETE FROM sof_montant_saisi_compte');

            // Lancements (éléments en CASCADE)
            $nExt = (int) $this->connection->executeStatement('DELETE FROM sof_extraction_lancement');

            // Lots Oracle : CASCADE sur ig_*, dc_*, beac, anomalies, etc.
            $nLots = (int) $this->connection->executeStatement(
                "DELETE FROM sof_lot_import WHERE {$predicatOracle}"
            );

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            $io->error('Échec de la purge : '.$e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Purge Oracle terminée : %d lot(s), %d lancement(s), %d ligne(s) fléchée(s), %d montant(s) mensuel(s), %d saisie(s), %d rapprochement(s). Lots Excel conservés : %d.',
            $nLots,
            $nExt,
            $nLf,
            $nMm,
            $nSaisi,
            $nRapp,
            $counts['lots_excel'],
        ));

        return Command::SUCCESS;
    }
}
