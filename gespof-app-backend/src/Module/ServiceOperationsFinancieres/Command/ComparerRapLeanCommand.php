<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Compare SQL Forms baseline vs détail lean (+ KPIs) pour Situation des RAP.
 *
 * Par défaut : totaux via SQL KPIs (adapté à une année entière).
 * Option --empreinte : charge le détail pour empreinte ligne (plages courtes).
 *
 *   php bin/console sof:rap:comparer-lean --debut=2022-01-01 --fin=2022-12-31
 *   php bin/console sof:rap:comparer-lean --debut=2022-05-01 --fin=2022-05-31 --empreinte
 */
#[AsCommand(
    name: 'sof:rap:comparer-lean',
    description: 'Compare XRAV/CDEL baseline Forms vs SQL lean (+ KPIs) sur une plage.',
)]
final class ComparerRapLeanCommand extends Command
{
    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('debut', null, InputOption::VALUE_REQUIRED, 'Date début Y-m-d (topbar)', '2022-05-01')
            ->addOption('fin', null, InputOption::VALUE_REQUIRED, 'Date fin Y-m-d (topbar)', '2022-05-31')
            ->addOption('empreinte', null, InputOption::VALUE_NONE, 'Comparer aussi l’empreinte détail (lourd)')
            ->addOption('max-ecarts', null, InputOption::VALUE_REQUIRED, 'Nb max d’écarts affichés', '20');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        set_time_limit(0);

        $debutStr = (string) $input->getOption('debut');
        $finStr = (string) $input->getOption('fin');
        $avecEmpreinte = (bool) $input->getOption('empreinte');
        $maxEcarts = max(1, (int) $input->getOption('max-ecarts'));

        $debut = \DateTimeImmutable::createFromFormat('!Y-m-d', $debutStr);
        $fin = \DateTimeImmutable::createFromFormat('!Y-m-d', $finStr);
        if (!$debut instanceof \DateTimeImmutable || !$fin instanceof \DateTimeImmutable) {
            $io->error('Dates invalides (attendu Y-m-d).');

            return Command::FAILURE;
        }

        $debutFr = $debut->format('d/m/Y');
        $finFr = $fin->format('d/m/Y');
        $exercice = (int) $fin->format('Y');

        $io->title('Situation RAP — baseline Forms vs SQL lean');
        $io->listing([
            sprintf('Plage %s → %s', $debutStr, $finStr),
            sprintf('CDEL exercice = %d (année de fin topbar)', $exercice),
            $avecEmpreinte
                ? 'Mode : totaux KPI + empreinte détail'
                : 'Mode : totaux KPI uniquement (ajouter --empreinte pour le détail)',
        ]);

        $ok = true;

        $io->section('1. XRAV (dc-xrav) — totaux KPI');
        $ok = $this->comparerXravTotaux($io, $debutFr, $finFr) && $ok;
        if ($avecEmpreinte) {
            $io->section('1b. XRAV — empreinte détail');
            $ok = $this->comparerXravEmpreinte($io, $debutFr, $finFr, $maxEcarts) && $ok;
        }

        $io->section('2. CDEL (dc-cdel) — totaux KPI');
        $ok = $this->comparerCdelTotaux($io, $exercice) && $ok;
        if ($avecEmpreinte) {
            $io->section('2b. CDEL — empreinte détail');
            $ok = $this->comparerCdelEmpreinte($io, $exercice, $maxEcarts) && $ok;
        }

        if ($ok) {
            $io->success('Verdict : lean = baseline Forms (totaux KPI'
                .($avecEmpreinte ? ' + empreinte' : '')
                .').');

            return Command::SUCCESS;
        }

        $io->error('Verdict : écarts détectés — revoir les SQL lean / KPIs.');

        return Command::FAILURE;
    }

    private function comparerXravTotaux(SymfonyStyle $io, string $debutFr, string $finFr): bool
    {
        $params = ['d_debut' => $debutFr, 'd_fin' => $finFr];

        $io->text('KPI baseline Forms…');
        $t0 = microtime(true);
        $baseRows = $this->scriptPoolSof->extraireFichierSql(
            'dc-rap-mode-bop-xrav-baseline-kpis.sql',
            $params,
        );
        $msB = (int) round((microtime(true) - $t0) * 1000);
        $base = $this->normaliserKpisXrav($baseRows[0] ?? []);

        $io->text('KPI lean…');
        $t1 = microtime(true);
        $lean = $this->scriptPoolSof->extraireDcRapModeBopKpis($debutFr, $finFr);
        $msL = (int) round((microtime(true) - $t1) * 1000);

        $io->table(
            ['Indicateur', 'Baseline KPI', 'Lean KPI'],
            [
                ['nb_lignes', (string) $base['nb_lignes'], (string) $lean['nb_lignes']],
                ['total_rap', $base['total_rap'], $lean['total_rap']],
                ['total_m_brut', $base['total_m_brut'], $lean['total_m_brut']],
                ['durée_ms', (string) $msB, (string) $msL],
            ],
        );

        if ($base['nb_lignes'] === $lean['nb_lignes']
            && bccomp($base['total_rap'], $lean['total_rap'], 2) === 0
            && bccomp($base['total_m_brut'], $lean['total_m_brut'], 2) === 0
        ) {
            $io->success(sprintf('XRAV totaux identiques (gain %d ms sur KPI)', $msB - $msL));

            return true;
        }

        $io->error('XRAV totaux KPI différents.');

        return false;
    }

    private function comparerCdelTotaux(SymfonyStyle $io, int $exercice): bool
    {
        $params = ['exercice' => $exercice];

        $io->text('KPI baseline Forms…');
        $t0 = microtime(true);
        $baseRows = $this->scriptPoolSof->extraireFichierSql(
            'dc-situation-credits-delegues-cdel-baseline-kpis.sql',
            $params,
        );
        $msB = (int) round((microtime(true) - $t0) * 1000);
        $base = $this->normaliserKpisCdel($baseRows[0] ?? []);

        $io->text('KPI lean…');
        $t1 = microtime(true);
        $lean = $this->scriptPoolSof->extraireDcSituationCreditsDeleguesKpis($exercice);
        $msL = (int) round((microtime(true) - $t1) * 1000);

        $io->table(
            ['Indicateur', 'Baseline KPI', 'Lean KPI'],
            [
                ['nb_lignes', (string) $base['nb_lignes'], (string) $lean['nb_lignes']],
                ['total_m_del', $base['total_m_del'], $lean['total_m_del']],
                ['total_m_regl', $base['total_m_regl'], $lean['total_m_regl']],
                ['total_rap', $base['total_rap'], $lean['total_rap']],
                ['durée_ms', (string) $msB, (string) $msL],
            ],
        );

        if ($base['nb_lignes'] === $lean['nb_lignes']
            && bccomp($base['total_m_del'], $lean['total_m_del'], 2) === 0
            && bccomp($base['total_m_regl'], $lean['total_m_regl'], 2) === 0
            && bccomp($base['total_rap'], $lean['total_rap'], 2) === 0
        ) {
            $io->success(sprintf('CDEL totaux identiques (gain %d ms sur KPI)', $msB - $msL));

            return true;
        }

        $io->error('CDEL totaux KPI différents.');

        return false;
    }

    private function comparerXravEmpreinte(
        SymfonyStyle $io,
        string $debutFr,
        string $finFr,
        int $maxEcarts,
    ): bool {
        $params = ['d_debut' => $debutFr, 'd_fin' => $finFr];
        $io->text('Chargement détail baseline + lean (peut être long)…');
        $base = $this->scriptPoolSof->extraireFichierSql('dc-rap-mode-bop-xrav.baseline.sql', $params);
        $lean = $this->scriptPoolSof->extraireFichierSql('dc-rap-mode-bop-xrav.sql', $params);
        $io->text(sprintf('Lignes baseline %d · lean %d', count($base), count($lean)));

        $ecarts = $this->diffEmpreintes(
            $this->empreintesXrav($base),
            $this->empreintesXrav($lean),
        );
        if ($ecarts === []) {
            $io->success('Empreinte XRAV identique.');

            return true;
        }
        $io->warning(sprintf('%d écart(s) d’empreinte XRAV', count($ecarts)));
        $this->afficherEcarts($io, $ecarts, $maxEcarts);

        return false;
    }

    private function comparerCdelEmpreinte(SymfonyStyle $io, int $exercice, int $maxEcarts): bool
    {
        $params = ['exercice' => $exercice];
        $base = $this->scriptPoolSof->extraireFichierSql(
            'dc-situation-credits-delegues-cdel.baseline.sql',
            $params,
        );
        $lean = $this->scriptPoolSof->extraireFichierSql(
            'dc-situation-credits-delegues-cdel.sql',
            $params,
        );
        $io->text(sprintf('Lignes baseline %d · lean %d', count($base), count($lean)));

        $ecarts = $this->diffEmpreintes(
            $this->empreintesCdel($base),
            $this->empreintesCdel($lean),
        );
        if ($ecarts === []) {
            $io->success('Empreinte CDEL identique.');

            return true;
        }
        $io->warning(sprintf('%d écart(s) d’empreinte CDEL', count($ecarts)));
        $this->afficherEcarts($io, $ecarts, $maxEcarts);

        return false;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{nb_lignes: int, total_rap: string, total_m_brut: string}
     */
    private function normaliserKpisXrav(array $row): array
    {
        return [
            'nb_lignes' => (int) ($row['nb_lignes'] ?? $row['NB_LIGNES'] ?? 0),
            'total_rap' => Montant::normaliser((string) ($row['total_rap'] ?? $row['TOTAL_RAP'] ?? '0')),
            'total_m_brut' => Montant::normaliser((string) ($row['total_m_brut'] ?? $row['TOTAL_M_BRUT'] ?? '0')),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{nb_lignes: int, total_m_del: string, total_m_regl: string, total_rap: string}
     */
    private function normaliserKpisCdel(array $row): array
    {
        return [
            'nb_lignes' => (int) ($row['nb_lignes'] ?? $row['NB_LIGNES'] ?? 0),
            'total_m_del' => Montant::normaliser((string) ($row['total_m_del'] ?? $row['TOTAL_M_DEL'] ?? '0')),
            'total_m_regl' => Montant::normaliser((string) ($row['total_m_regl'] ?? $row['TOTAL_M_REGL'] ?? '0')),
            'total_rap' => Montant::normaliser((string) ($row['total_rap'] ?? $row['TOTAL_RAP'] ?? '0')),
        ];
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, string>
     */
    private function empreintesXrav(array $lignes): array
    {
        /** @var array<string, list<string>> $acc */
        $acc = [];
        foreach ($lignes as $l) {
            $cle = implode('|', [
                (string) LigneImportUtilitaire::cellule($l, 'ORDONNANCE'),
                (string) LigneImportUtilitaire::cellule($l, 'N_LIG'),
                (string) LigneImportUtilitaire::cellule($l, 'ORIG'),
                (string) LigneImportUtilitaire::cellule($l, 'C_CATEG'),
                (string) LigneImportUtilitaire::cellule($l, 'MATRIC'),
            ]);
            $val = Montant::normaliser((string) LigneImportUtilitaire::cellule($l, 'RAP')).':'
                .Montant::normaliser((string) (LigneImportUtilitaire::cellule($l, 'M_BRUT') ?? '0'));
            $acc[$cle][] = $val;
        }
        $map = [];
        foreach ($acc as $cle => $vals) {
            sort($vals);
            $map[$cle] = implode(';', $vals);
        }
        ksort($map);

        return $map;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, string>
     */
    private function empreintesCdel(array $lignes): array
    {
        $map = [];
        foreach ($lignes as $l) {
            $cle = implode('|', [
                (string) LigneImportUtilitaire::cellule($l, 'AAGEST'),
                (string) LigneImportUtilitaire::cellule($l, 'N_AD'),
                (string) LigneImportUtilitaire::cellule($l, 'C_PCB'),
            ]);
            $map[$cle] = Montant::normaliser((string) (LigneImportUtilitaire::cellule($l, 'M_DEL') ?? '0')).':'
                .Montant::normaliser((string) (LigneImportUtilitaire::cellule($l, 'M_REGL') ?? '0')).':'
                .Montant::normaliser((string) (LigneImportUtilitaire::cellule($l, 'RAP') ?? '0'));
        }
        ksort($map);

        return $map;
    }

    /**
     * @param array<string, string> $a
     * @param array<string, string> $b
     *
     * @return list<array{cle: string, baseline: string, lean: string}>
     */
    private function diffEmpreintes(array $a, array $b): array
    {
        $ecarts = [];
        $cles = array_unique([...array_keys($a), ...array_keys($b)]);
        sort($cles);
        foreach ($cles as $cle) {
            $va = $a[$cle] ?? '∅';
            $vb = $b[$cle] ?? '∅';
            if ($va !== $vb) {
                $ecarts[] = ['cle' => $cle, 'baseline' => $va, 'lean' => $vb];
            }
        }

        return $ecarts;
    }

    /**
     * @param list<array{cle: string, baseline: string, lean: string}> $ecarts
     */
    private function afficherEcarts(SymfonyStyle $io, array $ecarts, int $max): void
    {
        $slice = array_slice($ecarts, 0, $max);
        $tronque = static function (string $s): string {
            return mb_strlen($s) > 80 ? mb_substr($s, 0, 77).'…' : $s;
        };
        $io->table(
            ['Clé', 'Baseline', 'Lean'],
            array_map(
                static fn (array $e): array => [
                    $tronque($e['cle']),
                    $tronque($e['baseline']),
                    $tronque($e['lean']),
                ],
                $slice,
            ),
        );
        if (count($ecarts) > $max) {
            $io->text(sprintf('… %d autre(s)', count($ecarts) - $max));
        }
    }
}
