<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Lots actifs des imports de lots dont les dates ont pu être lues de travers avant la lecture des
 * valeurs brutes (consolidation des imports) : la valeur affichée m/j/aaaa était relue en j/m/aaaa,
 * le jour et le mois s'inversaient, et un jour au-delà de 12 donnait une date vide.
 *
 * Lecture seule : rien n'est modifié ni réimporté. Par lot : lignes sans date, et lignes dont la date
 * sort de la plage du lot alors que la date inversée (jour ≤ 12) y entre. Une inversion qui reste dans
 * la plage (3 février lu 2 mars dans un lot de janvier à novembre) ne se voit pas : tout lot importé par
 * fichier Excel avant le correctif est à vérifier.
 */
#[AsCommand(
    name: 'sof:imports:dates-suspectes',
    description: 'Liste les lots importés dont les dates ont pu être inversées (lecture seule).',
)]
final class DatesSuspectesImportCommand extends Command
{
    /** Table des lignes et colonne de date de chaque import de lot. */
    private const TABLES = [
        'sof_ig_operation' => 'd_cpta',
        'sof_dc_reglement' => 'dat_regl',
        'sof_dc_mandat' => 'coalesce(dat_regl, d_emis)',
    ];

    public function __construct(private readonly Connection $connexion)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $lignes = [];
        foreach (self::TABLES as $table => $date) {
            $lignes = array_merge($lignes, $this->connexion->fetchAllAssociative(sprintf(
                <<<'SQL'
                    SELECT l.id, l.parametres->>'source' AS source, coalesce(l.parametres->>'mode', '') AS mode,
                           to_char(l.importe_le, 'DD/MM/YYYY') AS importe_le, l.nb_lignes,
                           count(*) FILTER (WHERE x.d IS NULL) AS sans_date,
                           count(*) FILTER (WHERE x.d IS NOT NULL
                               AND (x.d < (l.parametres->>'date_debut')::date OR x.d > (l.parametres->>'date_fin')::date)
                               AND (CASE WHEN extract(day FROM x.d) <= 12
                                         THEN make_date(extract(year FROM x.d)::int, extract(day FROM x.d)::int, extract(month FROM x.d)::int) END)
                                   BETWEEN (l.parametres->>'date_debut')::date AND (l.parametres->>'date_fin')::date) AS inversees
                    FROM sof_lot_import l
                    JOIN (SELECT lot_id, %s AS d FROM %s) x ON x.lot_id = l.id
                    WHERE l.statut = 'ACTIF'
                    GROUP BY l.id
                    ORDER BY l.parametres->>'source', l.id
                    SQL,
                $date,
                $table,
            )));
        }

        if ($lignes === []) {
            $io->success('Aucun lot actif dans les imports de lots.');

            return Command::SUCCESS;
        }
        $io->table(
            ['Lot', 'Source', 'Mode', 'Importé le', 'Lignes', 'Sans date', 'Inversées hors plage'],
            array_map(static fn (array $l): array => [$l['id'], $l['source'], $l['mode'], $l['importe_le'], $l['nb_lignes'], $l['sans_date'], $l['inversees']], $lignes),
        );
        $io->note('Lecture seule. Les lots en mode « excel » importés avant le correctif sont à vérifier, même sans ligne signalée.');

        return Command::SUCCESS;
    }
}
