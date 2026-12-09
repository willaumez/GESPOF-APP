<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionAgreagatsComparateur;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCalcul;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesOracleMapper;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDotations;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Vérifie que les SQL agrégés Oracle produisent les mêmes montants que
 * l’agrégation PHP du détail Forms (filtres métier REG / titre 2 / G_NAT / EX·ANT).
 *
 *   php bin/console sof:execution:comparer-agreg --debut=2025-01-01 --fin=2025-11-30
 */
#[AsCommand(
    name: 'sof:execution:comparer-agreg',
    description: 'Compare SQL agrégés Oracle vs agrégation PHP du détail XRGV/XLOP (métier).',
)]
final class ComparerExecutionAgreagatCommand extends Command
{
    public function __construct(
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly ScriptPoolSof $scriptPoolSof,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('debut', null, InputOption::VALUE_REQUIRED, 'Date début Y-m-d', '2025-01-01')
            ->addOption('fin', null, InputOption::VALUE_REQUIRED, 'Date fin Y-m-d', '2025-11-30')
            ->addOption('mode', null, InputOption::VALUE_REQUIRED, 'titre2 classeur|script', 'classeur')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Invalider caches Oracle détail')
            ->addOption(
                'tolerance',
                null,
                InputOption::VALUE_REQUIRED,
                'Écart montant accepté (FCFA)',
                '0.00',
            )
            ->addOption(
                'max-ecarts',
                null,
                InputOption::VALUE_REQUIRED,
                'Nb max d’écarts affichés par famille',
                '25',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '900');
        }

        $debutStr = (string) $input->getOption('debut');
        $finStr = (string) $input->getOption('fin');
        $mode = (string) $input->getOption('mode') === 'script' ? 'script' : 'classeur';
        $force = (bool) $input->getOption('force');
        $tolerance = (string) $input->getOption('tolerance');
        $maxEcarts = max(1, (int) $input->getOption('max-ecarts'));

        $debut = \DateTimeImmutable::createFromFormat('!Y-m-d', $debutStr);
        $fin = \DateTimeImmutable::createFromFormat('!Y-m-d', $finStr);
        if (!$debut instanceof \DateTimeImmutable || !$fin instanceof \DateTimeImmutable) {
            $io->error('Dates invalides (attendu Y-m-d).');

            return Command::FAILURE;
        }

        $annee = (int) $fin->format('Y');
        $plage = new PlageDates($debut, $fin);
        $debutFr = $debut->format('d/m/Y');
        $finFr = $fin->format('d/m/Y');

        $io->title('Comparaison Exécution — détail Forms vs SQL agrégé');
        $io->listing([
            sprintf('Plage %s → %s (exercice %d)', $debutStr, $finStr, $annee),
            sprintf('Titre 2 courant : %s', $mode),
            sprintf('Tolérance : %s FCFA', $tolerance),
            'Référence métier = PHP (REG + titre 2 + dédup CleDoublonXrgv)',
            'Oracle agrégé = GROUP BY lean (sans ROW_NUMBER) — écart dédup ~19 l./an attendu',
        ]);

        $io->section('1. Lecture détail Oracle (dc-xrgv / dc-xlop)');
        $t0 = microtime(true);
        try {
            $this->oracleLecture->prechauffer(['dc-xrgv', 'dc-xlop'], $plage, $force);
            $xrgvData = $this->oracleLecture->lireToutes('dc-xrgv', $plage, false);
            $xlopData = $this->oracleLecture->lireToutes('dc-xlop', $plage, false);
        } catch (\Throwable $e) {
            $io->error('Lecture détail impossible : '.$e->getMessage());

            return Command::FAILURE;
        }
        $io->text(sprintf(
            'XRGV %d lignes · XLOP %d lignes · %d ms',
            $xrgvData['nombre'] ?? count($xrgvData['lignes'] ?? []),
            $xlopData['nombre'] ?? count($xlopData['lignes'] ?? []),
            (int) round((microtime(true) - $t0) * 1000),
        ));

        $xrgv = $this->normaliserXrgv($xrgvData['lignes'] ?? []);
        $xlop = $this->normaliserXlop($xlopData['lignes'] ?? []);
        $io->text(sprintf('Normalisées : XRGV %d · XLOP %d', count($xrgv), count($xlop)));

        $io->section('2. Lecture SQL agrégés Oracle');
        $t1 = microtime(true);
        try {
            $oraXrgvTg = $this->scriptPoolSof->extraireExecutionXrgvAgregTitreGnat($debutFr, $finFr, $mode);
            $oraXrgvMp = $this->scriptPoolSof->extraireExecutionXrgvAgregMissionProg($debutFr, $finFr, $mode);
            $oraXlopTg = $this->scriptPoolSof->extraireExecutionXlopAgregTitreGnat($debutFr, $finFr, $annee);
            $oraXlopMp = $this->scriptPoolSof->extraireExecutionXlopAgregMissionProg($debutFr, $finFr, $annee);
        } catch (\Throwable $e) {
            $io->error('Lecture agrégats impossible : '.$e->getMessage());

            return Command::FAILURE;
        }
        $io->text(sprintf(
            'Buckets Oracle : XRGV titre×g_nat %d · mission×prog %d · XLOP titre×g_nat %d · mission×prog %d · %d ms',
            count($oraXrgvTg),
            count($oraXrgvMp),
            count($oraXlopTg),
            count($oraXlopMp),
            (int) round((microtime(true) - $t1) * 1000),
        ));

        $refXrgvTg = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail($xrgv, $annee, $mode, true);
        $refXrgvMp = ExecutionAgreagatsComparateur::bucketsXrgvMissionProgDepuisDetail($xrgv, $annee, $mode, true);
        $refXrgvTgSans = ExecutionAgreagatsComparateur::bucketsXrgvTitreGnatDepuisDetail($xrgv, $annee, $mode, false);
        $refXlopTg = ExecutionAgreagatsComparateur::bucketsXlopTitreGnatDepuisDetail($xlop);
        $refXlopMp = ExecutionAgreagatsComparateur::bucketsXlopMissionProgDepuisDetail($xlop);

        $oraIdxXrgvTg = ExecutionAgreagatsComparateur::indexerBucketsOracle(
            $oraXrgvTg,
            ['titre', 'g_nat'],
            ['regl_ex', 'regl_ant'],
        );
        $oraIdxXrgvMp = ExecutionAgreagatsComparateur::indexerBucketsOracle(
            $oraXrgvMp,
            ['mission', 'prog'],
            ['regl_ex', 'regl_ant'],
        );
        $oraIdxXlopTg = ExecutionAgreagatsComparateur::indexerBucketsOracle(
            $oraXlopTg,
            ['titre', 'g_nat'],
            ['ordonne'],
        );
        $oraIdxXlopMp = ExecutionAgreagatsComparateur::indexerBucketsOracle(
            $oraXlopMp,
            ['mission', 'prog'],
            ['ordonne'],
        );

        $io->section('3. Totaux globaux');
        $rows = [
            [
                'XRGV regl_ex titre×g_nat',
                ExecutionAgreagatsComparateur::totalColonne($refXrgvTg, 'regl_ex'),
                ExecutionAgreagatsComparateur::totalColonne($refXrgvTgSans, 'regl_ex'),
                ExecutionAgreagatsComparateur::totalColonne($oraIdxXrgvTg, 'regl_ex'),
            ],
            [
                'XRGV regl_ant titre×g_nat',
                ExecutionAgreagatsComparateur::totalColonne($refXrgvTg, 'regl_ant'),
                ExecutionAgreagatsComparateur::totalColonne($refXrgvTgSans, 'regl_ant'),
                ExecutionAgreagatsComparateur::totalColonne($oraIdxXrgvTg, 'regl_ant'),
            ],
            [
                'XRGV regl_ex mission×prog',
                ExecutionAgreagatsComparateur::totalColonne($refXrgvMp, 'regl_ex'),
                '—',
                ExecutionAgreagatsComparateur::totalColonne($oraIdxXrgvMp, 'regl_ex'),
            ],
            [
                'XLOP ordonné titre×g_nat',
                ExecutionAgreagatsComparateur::totalColonne($refXlopTg, 'ordonne'),
                '—',
                ExecutionAgreagatsComparateur::totalColonne($oraIdxXlopTg, 'ordonne'),
            ],
            [
                'XLOP ordonné mission×prog',
                ExecutionAgreagatsComparateur::totalColonne($refXlopMp, 'ordonne'),
                '—',
                ExecutionAgreagatsComparateur::totalColonne($oraIdxXlopMp, 'ordonne'),
            ],
        ];
        $io->table(['Famille', 'PHP + dédup (métier)', 'PHP sans dédup', 'Oracle agrégé'], $rows);

        $io->section('4. Écarts bucket (réf. métier = PHP + dédup)');
        $familles = [
            'XRGV titre×g_nat' => [
                ExecutionAgreagatsComparateur::diffMontants($refXrgvTg, $oraIdxXrgvTg, ['regl_ex', 'regl_ant'], $tolerance),
                ExecutionAgreagatsComparateur::diffMontants($refXrgvTgSans, $oraIdxXrgvTg, ['regl_ex', 'regl_ant'], $tolerance),
            ],
            'XRGV mission×prog' => [
                ExecutionAgreagatsComparateur::diffMontants($refXrgvMp, $oraIdxXrgvMp, ['regl_ex', 'regl_ant'], $tolerance),
                null,
            ],
            'XLOP titre×g_nat' => [
                ExecutionAgreagatsComparateur::diffMontants($refXlopTg, $oraIdxXlopTg, ['ordonne'], $tolerance),
                null,
            ],
            'XLOP mission×prog' => [
                ExecutionAgreagatsComparateur::diffMontants($refXlopMp, $oraIdxXlopMp, ['ordonne'], $tolerance),
                null,
            ],
        ];

        $okMetier = true;
        $okSansDedup = true;
        foreach ($familles as $lib => [$ecartsMetier, $ecartsSans]) {
            $n = count($ecartsMetier);
            if ($n === 0) {
                $io->success(sprintf('%s : identique au détail PHP (+ dédup)', $lib));
            } else {
                $okMetier = false;
                $io->warning(sprintf('%s : %d écart(s) vs PHP + dédup', $lib, $n));
                $this->afficherEcarts($io, $ecartsMetier, $maxEcarts);
            }
            if ($ecartsSans !== null) {
                $n2 = count($ecartsSans);
                if ($n2 === 0) {
                    $io->text(sprintf('  ↳ vs PHP sans dédup : identique (SQL lean aligné)'));
                } else {
                    $okSansDedup = false;
                    $io->text(sprintf('  ↳ vs PHP sans dédup : %d écart(s) — à investiguer', $n2));
                    $this->afficherEcarts($io, $ecartsSans, min(10, $maxEcarts));
                }
            }
        }

        $io->section('5. Contrôle métier unitaire (échantillon titre 2 / G_NAT)');
        $echantillonTitre2 = 0;
        $echantillonGnat = 0;
        foreach ($xrgv as $r) {
            $titre = (string) ($r['titre'] ?? '');
            $nat = (string) ($r['nat'] ?? '');
            if (ExecutionDotations::normaliserTitre($titre) === '2') {
                ++$echantillonTitre2;
            }
            if (ExecutionDepensesCalcul::gNat($nat) === intdiv((int) preg_replace('/\D+/', '', $nat), 10000)
                || $nat === '' || preg_replace('/\D+/', '', $nat) === '0') {
                ++$echantillonGnat;
            }
        }
        $io->text(sprintf(
            'Lignes XRGV titre 2 dans le détail : %d · cohérence gNat sur échantillon : %d / %d',
            $echantillonTitre2,
            $echantillonGnat,
            count($xrgv),
        ));
        $io->text(sprintf(
            'garderTitre2Courant(669101, classeur)=%s · (605200, classeur)=%s · (669101, script)=%s',
            ExecutionDepensesCalcul::garderTitre2Courant('669101', 'classeur') ? 'oui' : 'non',
            ExecutionDepensesCalcul::garderTitre2Courant('605200', 'classeur') ? 'oui' : 'non',
            ExecutionDepensesCalcul::garderTitre2Courant('669101', 'script') ? 'oui' : 'non',
        ));

        if ($okMetier) {
            $io->success('Verdict : agrégats Oracle = détail PHP (filtres métier + dédup).');

            return Command::SUCCESS;
        }

        if ($okSansDedup) {
            $io->warning(
                'Verdict : écarts uniquement liés à la dédup XRGV (~19 lignes Forms/an). '
                .'Montants Oracle = PHP sans dédup. Accepter ou réintroduire ROW_NUMBER si exigé.',
            );

            return Command::SUCCESS;
        }

        $io->error('Verdict : écarts structurels au-delà de la dédup — revoir les SQL agrégés / filtres.');

        return Command::FAILURE;
    }

    /**
     * @param list<array<string, mixed>> $brutes
     *
     * @return list<array<string, mixed>>
     */
    private function normaliserXrgv(array $brutes): array
    {
        $out = [];
        foreach ($brutes as $lig) {
            try {
                $out[] = ExecutionDepensesOracleMapper::normaliserXrgv($lig);
            } catch (DonneesInvalidesException) {
                // Lignes incomplètes ignorées (même esprit que le chemin détail).
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $brutes
     *
     * @return list<array<string, mixed>>
     */
    private function normaliserXlop(array $brutes): array
    {
        $out = [];
        foreach ($brutes as $lig) {
            try {
                $out[] = ExecutionDepensesOracleMapper::normaliserXlop($lig);
            } catch (DonneesInvalidesException) {
                // ignore
            }
        }

        return $out;
    }

    /**
     * @param list<array{cle: string, col: string, attendu: string, obtenu: string, ecart: string}> $ecarts
     */
    private function afficherEcarts(SymfonyStyle $io, array $ecarts, int $max): void
    {
        $slice = array_slice($ecarts, 0, $max);
        $io->table(
            ['Clé', 'Colonne', 'PHP (réf.)', 'Oracle', 'Écart'],
            array_map(
                static fn (array $e): array => [
                    $e['cle'],
                    $e['col'],
                    $e['attendu'],
                    $e['obtenu'],
                    $e['ecart'],
                ],
                $slice,
            ),
        );
        if (count($ecarts) > $max) {
            $io->text(sprintf('… %d autres écart(s) non affichés', count($ecarts) - $max));
        }
    }
}
