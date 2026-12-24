<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Captures (sof_page_snapshot) des pages Oracle retirées, que plus rien ne lit : les règlements sur
 * ordonnances et les crédits délégués ont leur chaîne du mois.
 *
 * Par défaut, simulation : nombre de captures et taille, sans rien supprimer. La suppression ne se
 * fait qu'avec --force. Une page encore au catalogue (SofPageOracleCatalogue) n'est jamais purgée.
 */
#[AsCommand(
    name: 'sof:snapshots:purger-pages-retirees',
    description: 'Supprime les captures des pages retirées (simulation par défaut, --force pour supprimer).',
)]
final class PurgerSnapshotsPagesRetireesCommand extends Command
{
    /** Pages Oracle retirées du catalogue (étapes D des chaînes règlements et crédits délégués). */
    public const PAGES_RETIREES = ['depenses.ordonnances', 'depenses.credits-delegues', 'depenses.avances'];

    public function __construct(private readonly Connection $connexion)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulation (par défaut) : affiche les volumes sans supprimer')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Supprime les captures');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $encoreAuCatalogue = array_values(array_filter(self::PAGES_RETIREES, SofPageOracleCatalogue::connu(...)));
        if ($encoreAuCatalogue !== []) {
            $io->error(sprintf('Page encore au catalogue, purge refusée : %s.', implode(', ', $encoreAuCatalogue)));

            return Command::FAILURE;
        }
        $supprimer = (bool) $input->getOption('force') && !(bool) $input->getOption('dry-run');

        $volumes = $this->connexion->fetchAllAssociative(
            'SELECT page_code, count(*) AS captures, coalesce(sum(pg_column_size(s.*)), 0) AS octets
               FROM sof_page_snapshot s WHERE page_code IN (:pages) GROUP BY page_code ORDER BY page_code',
            ['pages' => self::PAGES_RETIREES],
            ['pages' => ArrayParameterType::STRING],
        );
        $parPage = array_column($volumes, null, 'page_code');
        $total = array_sum(array_map(static fn (array $v): int => (int) $v['captures'], $volumes));
        $io->table(
            ['Page', 'Captures', 'Taille'],
            array_map(static fn (string $p): array => [$p, (int) ($parPage[$p]['captures'] ?? 0), self::taille((int) ($parPage[$p]['octets'] ?? 0))], self::PAGES_RETIREES),
        );

        if (!$supprimer) {
            $io->note(sprintf('Simulation : %d capture(s) seraient supprimées. Relancer avec --force pour supprimer.', $total));

            return Command::SUCCESS;
        }
        $supprimees = (int) $this->connexion->executeStatement(
            'DELETE FROM sof_page_snapshot WHERE page_code IN (:pages)',
            ['pages' => self::PAGES_RETIREES],
            ['pages' => ArrayParameterType::STRING],
        );
        $io->success(sprintf('%d capture(s) supprimée(s).', $supprimees));

        return Command::SUCCESS;
    }

    private static function taille(int $octets): string
    {
        return $octets >= 1048576
            ? sprintf('%.1f Mo', $octets / 1048576)
            : ($octets >= 1024 ? sprintf('%.1f Ko', $octets / 1024) : $octets.' o');
    }
}
