<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Repository\LoiFinancesRepository;
use App\Module\ServiceOperationsFinancieres\Repository\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Repository\RapAnterieurLotRepository;
use App\Module\ServiceOperationsFinancieres\Repository\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDepensesCalcul;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDepensesOracleMapper;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDepensesParametres;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDotations;
use App\Module\ServiceOperationsFinancieres\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Support\OracleExtractionParallele;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Support\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Support\SrotAgregats;
use App\Shared\Exception\DonneesInvalidesException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Exécution des dépenses — SPEC-EXECUTION-DEPENSES (prévaut sur §10.2).
 * Mode agrégat Oracle (défaut) ou détail dc-xrgv/dc-xlop si SOF_EXEC_AGREG=0.
 */
class ExecutionDepensesService
{
    /** @var array<string, mixed>|null */
    private ?array $cacheResultat = null;

    private ?string $cacheCle = null;

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly LoiFinancesRepository $loiFinancesRepository,
        private readonly RapAnterieurLotRepository $rapAnterieurLotRepository,
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly DepensesManuellesService $depensesManuellesService,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly OracleExtractionParallele $extractionParallele,
        #[Autowire('%sof.execution.agregat_oracle%')]
        private readonly bool $utiliserAgreagatOracle = true,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function sources(?int $periodeId, ?PlageDates $plage, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);

        return [
            'periode' => $ctx['periode_meta'],
            'plage' => $ctx['plage_meta'],
            'sources' => $ctx['sources'],
            'stats' => $ctx['resultat']['stats'],
            'manques' => $ctx['manques'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function parTitres(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);

        return $this->enveloppeEtat($ctx, 'titre', $ctx['resultat']['titres']);
    }

    /**
     * @return array<string, mixed>
     */
    public function parTitresNatures(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);

        return $this->enveloppeEtat($ctx, 'titre_nature', $ctx['resultat']['titres_natures']);
    }

    /**
     * @return array<string, mixed>
     */
    public function parMissions(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);
        $missions = $ctx['resultat']['missions'];

        return $this->enveloppeEtat($ctx, 'mission_prog', $missions['lignes'], [
            'hors_lf' => $missions['hors_lf'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function horsOrdonnances(
        ?int $periodeId = null,
        ?PlageDates $plage = null,
        int $page = 1,
        int $pageSize = 50,
        bool $force = false,
    ): array {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);

        // SPEC §5.1 : pas de liste ni KPI si XRGV, XLOP ou RAP antérieurs manquent.
        $manquesGate = [];
        if (!$ctx['xrgv_disponible']) {
            $manquesGate[] = 'Source XRGV (règlements) manquante ou illisible — Imports › Extractions.';
        }
        if (!$ctx['xlop_disponible']) {
            $manquesGate[] = 'Source XLOP (ordonnances visées) manquante ou illisible — Imports › Extractions.';
        }
        if (!$ctx['rap_disponible']) {
            $manquesGate[] = 'RAP antérieurs absents pour l’exercice — Paramétrage › RAP antérieurs.';
        }
        $manques = array_values(array_unique([...$ctx['manques'], ...$manquesGate]));

        if ($manquesGate !== []) {
            return [
                'periode' => $ctx['periode_meta'],
                'plage' => $ctx['plage_meta'],
                'sources' => $ctx['sources'],
                'manques' => $manques,
                'kpis' => null,
                'nombre' => 0,
                'page' => max(1, $page),
                'page_size' => min(200, max(1, $pageSize)),
                'pages' => 0,
                'lignes' => [],
                'blocage_publication' => false,
            ];
        }

        $hors = $ctx['resultat']['hors_ordonnances'];
        $stats = $ctx['resultat']['stats'];

        // Mode agrégat : hors-ordos chargé seulement ici (SQL lourd, onglet dédié).
        if ($this->utiliserAgreagatOracle && $hors === []) {
            $horsPack = $this->chargerHorsOrdonnancesLazy($ctx, $force);
            $hors = $horsPack['hors'];
            $stats = [
                ...$stats,
                'hors_nb' => count($hors),
                'hors_total' => $horsPack['total'],
                'hors_part_pct' => $horsPack['part_pct'],
            ];
        }

        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $nombre = count($hors);
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        $slice = array_slice($hors, ($page - 1) * $pageSize, $pageSize);
        $lignes = [];
        foreach ($slice as $h) {
            $dat = $h['dat_regl'] ?? $h['date'] ?? null;
            if ($dat instanceof \DateTimeInterface) {
                $dat = $dat->format('d/m/Y');
            } elseif (is_string($dat) && preg_match('/^\d{4}-\d{2}-\d{2}/', $dat)) {
                $d = \DateTimeImmutable::createFromFormat('Y-m-d', substr($dat, 0, 10));
                $dat = $d instanceof \DateTimeImmutable ? $d->format('d/m/Y') : $dat;
            }
            $lignes[] = [
                'ordonnance' => trim((string) ($h['ordonnance'] ?? '')) !== ''
                    ? (string) $h['ordonnance']
                    : '—',
                'date' => $dat,
                'beneficiaire' => $h['nom'] ?? $h['beneficiaire'] ?? null,
                'titre' => $h['titre'] ?? null,
                'montant' => $h['m_regl'] ?? '0.00',
            ];
        }

        return [
            'periode' => $ctx['periode_meta'],
            'plage' => $ctx['plage_meta'],
            'sources' => $ctx['sources'],
            'manques' => $manques,
            'kpis' => [
                'nb_lignes' => $stats['hors_nb'],
                'total_hors' => $stats['hors_total'],
                'part_pct' => $stats['hors_part_pct'],
                'total_reglements' => $stats['total_reglements'],
            ],
            'nombre' => $nombre,
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'lignes' => $lignes,
            'blocage_publication' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function controles(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);

        return [
            'periode' => $ctx['periode_meta'],
            'plage' => $ctx['plage_meta'],
            'sources' => $ctx['sources'],
            'manques' => $ctx['manques'],
            'nb_restes_negatifs' => $ctx['resultat']['nb_restes_negatifs'],
            'blocage_publication' => false,
            'controles' => $ctx['resultat']['controles'],
        ];
    }

    /**
     * Résumé document §2.3 — hors lot (SPEC §7).
     *
     * @return array<string, mixed>
     */
    public function resume(?int $periodeId = null): array
    {
        $periode = $this->exigerPeriode($periodeId);

        return [
            'periode' => $this->metaPeriode($periode),
            'a_venir' => true,
            'message' => 'Document résumé de l’exécution (manuel §2.3) — à venir. Dépend de l’Équilibre SROT et des analyses de recettes.',
            'lignes' => [],
        ];
    }

    /**
     * @return array{chemin: string, nom: string}
     */
    public function exporterExcel(?int $periodeId, ?PlageDates $plage, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);
        $r = $ctx['resultat'];
        $tmp = tempnam(sys_get_temp_dir(), 'sof_exe_');
        if ($tmp === false) {
            throw new DonneesInvalidesException('Impossible de créer le fichier Excel.');
        }
        $chemin = $tmp.'.xlsx';
        @unlink($tmp);

        $writer = new XlsxWriter();
        $writer->openToFile($chemin);

        $this->ecrireFeuille($writer, 'Titre', $r['titres'], true);
        $this->ecrireFeuille($writer, 'Titre_Nature', $r['titres_natures']);
        $this->ecrireFeuille($writer, 'Mission_Programme', $r['missions']['lignes']);
        $this->ecrireFeuilleSimple($writer, 'Autres Règlements', $r['hors_ordonnances'], [
            'ordonnance', 'dat_regl', 'nom', 'titre', 'm_regl',
        ]);
        $this->ecrireFeuilleControles($writer, $r['controles']);
        $writer->close();

        $annee = $ctx['periode_meta']['exercice_annee'] ?? date('Y');

        return [
            'chemin' => $chemin,
            'nom' => sprintf('Execution_depenses_%s.xlsx', $annee),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function chargerEtCalculer(?int $periodeId, ?PlageDates $plage, bool $force): array
    {
        $this->preparerRuntime();
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $plageEff = $this->plageEffective($periode, $plage);
        $cle = sprintf(
            '%d|%s|%s',
            $periode->getId() ?? 0,
            $plageEff->debutIso(),
            $plageEff->finIso(),
        );
        if (!$force && $this->cacheCle === $cle && $this->cacheResultat !== null) {
            return $this->cacheResultat;
        }

        $clePartagee = 'sof.exec.depenses.'.($this->utiliserAgreagatOracle ? 'agreg.' : 'detail.').$cle;
        /** @var array<string, mixed> $out */
        $out = $this->oracleCache->obtenir(
            $clePartagee,
            function () use ($periode, $annee, $plageEff, $force): array {
                if ($this->utiliserAgreagatOracle) {
                    return $this->calculerDepuisAgreagats($periode, $annee, $plageEff, $force);
                }

                $manques = [];
                $sources = [];

                // XRGV ∥ XLOP (workers console) puis lecture cache.
                try {
                    $this->oracleLecture->prechauffer(['dc-xrgv', 'dc-xlop'], $plageEff, $force);
                } catch (\Throwable $e) {
                    $manques[] = 'Préchauffage Oracle parallèle : '.$e->getMessage();
                }

                $xrgv = $this->lireOracleSafe('dc-xrgv', $plageEff, false, $manques, $sources);
                $xlop = $this->lireOracleSafe('dc-xlop', $plageEff, false, $manques, $sources);

                $xrgvDisponible = empty($sources['dc-xrgv']['erreur']);
                $xlopDisponible = empty($sources['dc-xlop']['erreur']);

                $reglements = [];
                try {
                    foreach ($xrgv['lignes'] as $lig) {
                        $reglements[] = ExecutionDepensesOracleMapper::normaliserXrgv($lig);
                    }
                } catch (DonneesInvalidesException $e) {
                    $manques[] = $e->getMessage();
                    $reglements = [];
                    $xrgvDisponible = false;
                }

                $ordonnances = [];
                try {
                    foreach ($xlop['lignes'] as $lig) {
                        $ordonnances[] = ExecutionDepensesOracleMapper::normaliserXlop($lig);
                    }
                } catch (DonneesInvalidesException $e) {
                    $manques[] = $e->getMessage();
                    $ordonnances = [];
                    $xlopDisponible = false;
                }

                $rapAnterieurs = [];
                $rapDisponible = false;
                $lotRap = $this->rapAnterieurLotRepository->trouverDernier($annee);
                if ($lotRap === null) {
                    $manques[] = 'RAP antérieurs absents pour l’exercice.';
                    $sources['rap_anterieurs'] = ['nombre' => 0, 'total' => '0.00', 'extrait_le' => null];
                } else {
                    $rapDisponible = true;
                    $totalRap = '0.00';
                    foreach ($lotRap->getLignes() as $l) {
                        // SPEC §8 : toutes les lignes (CRN + ANT), pas de filtre ANT.
                        $rapAnterieurs[] = [
                            'ordonnance' => $l->getOrdonnance(),
                            'exercice' => $l->getExercice(),
                            'mis' => $l->getMis(),
                            'prog' => $l->getProg(),
                            'titre' => $l->getTitre(),
                            'nature' => $l->getNature(),
                            'nat' => $l->getNature(),
                            'rap' => $l->getRap(),
                            'statut' => $l->getStatut()->value,
                        ];
                        $totalRap = bcadd($totalRap, $l->getRap(), 2);
                    }
                    $sources['rap_anterieurs'] = [
                        'nombre' => count($rapAnterieurs),
                        'total' => $totalRap,
                        'extrait_le' => $lotRap->getImporteLe()->format(\DateTimeInterface::ATOM),
                    ];
                }

                $lfDepenses = [];
                $lois = $this->loiFinancesRepository->listerParExercice($annee);
                $loi = ExecutionDotations::loiEnVigueur($lois);
                if ($loi === null) {
                    $manques[] = 'Loi de finances absente.';
                    $sources['lf'] = ['nombre' => 0, 'total' => '0.00', 'type' => null];
                } else {
                    $totalLf = '0.00';
                    foreach ($loi->getDepenses() as $d) {
                        $row = [
                            'mission' => $d->getMission(),
                            'mis' => $d->getMission(),
                            'prog' => $d->getProg(),
                            'titre' => $d->getTitre(),
                            'nat' => $d->getNat(),
                            'montant' => $d->getMontant(),
                            'l_titre' => $d->getLTitre(),
                            'l_mis' => $d->getLMis(),
                            'l_prog' => $d->getLProg(),
                        ];
                        if (ExecutionDepensesCalcul::estLigneTotalLf($row)) {
                            continue;
                        }
                        $lfDepenses[] = $row;
                        $nat = trim((string) $d->getNat());
                        if ($nat === '' || $nat === '0' || $nat === '00') {
                            $totalLf = bcadd($totalLf, $d->getMontant(), 2);
                        }
                    }
                    $sources['lf'] = [
                        'nombre' => count($lfDepenses),
                        'total' => $totalLf,
                        'type' => $loi->getType()->value,
                    ];
                }

                $params = ExecutionDepensesParametres::defaut();
                $manuels = $this->construireManuels($annee, (int) $plageEff->fin->format('n'), $params, $lfDepenses);
                $blocs = $this->construireBlocs($annee, $periode->getMois());

                $resultat = ExecutionDepensesCalcul::calculer(
                    $annee,
                    $reglements,
                    $ordonnances,
                    $rapAnterieurs,
                    $lfDepenses,
                    $manuels,
                    $blocs,
                    null,
                    $params,
                );

                return [
                    'periode_meta' => $this->metaPeriode($periode),
                    'plage_meta' => [
                        'debut' => $plageEff->debutIso(),
                        'fin' => $plageEff->finIso(),
                    ],
                    'sources' => $sources,
                    'manques' => $manques,
                    'resultat' => $resultat,
                    'xrgv_disponible' => $xrgvDisponible,
                    'xlop_disponible' => $xlopDisponible,
                    'rap_disponible' => $rapDisponible,
                ];
            },
            $force,
        );
        $this->cacheCle = $cle;
        $this->cacheResultat = $out;

        return $out;
    }

    /**
     * Charge le détail hors-ordonnances à la demande (onglet dédié, mode agrégat).
     *
     * @param array<string, mixed> $ctx
     *
     * @return array{hors: list<array<string, mixed>>, total: string, part_pct: string}
     */
    private function chargerHorsOrdonnancesLazy(array $ctx, bool $force): array
    {
        $plageMeta = $ctx['plage_meta'] ?? [];
        $debutIso = (string) ($plageMeta['debut'] ?? '');
        $finIso = (string) ($plageMeta['fin'] ?? '');
        $annee = (int) ($ctx['periode_meta']['exercice_annee'] ?? date('Y'));
        $debut = \DateTimeImmutable::createFromFormat('Y-m-d', $debutIso)
            ?: new \DateTimeImmutable('first day of January '.$annee);
        $fin = \DateTimeImmutable::createFromFormat('Y-m-d', $finIso)
            ?: new \DateTimeImmutable('today');
        $debutFr = $debut->format('d/m/Y');
        $finFr = $fin->format('d/m/Y');
        $mode = ExecutionDepensesParametres::defaut()->titre2Courant;
        $cle = sprintf('sof.ora.exec.agreg.%s.%s.%s.ho', $debut->format('Ymd'), $fin->format('Ymd'), $mode);

        $brutes = $this->oracleCache->obtenir(
            $cle,
            fn (): array => $this->scriptPoolSof->extraireExecutionXrgvHorsOrdonnances($debutFr, $finFr, $annee, $mode),
            $force,
        );

        $setRap = [];
        $lotRap = $this->rapAnterieurLotRepository->trouverDernier($annee);
        if ($lotRap !== null) {
            foreach ($lotRap->getLignes() as $l) {
                $ord = trim($l->getOrdonnance());
                if ($ord !== '') {
                    $setRap[$ord] = true;
                }
            }
        }

        $hors = [];
        $total = '0.00';
        foreach ($brutes as $lig) {
            try {
                $n = ExecutionDepensesOracleMapper::normaliserXrgv($lig);
            } catch (DonneesInvalidesException) {
                $n = [
                    'ordonnance' => LigneImportUtilitaire::cellule($lig, 'ORDONNANCE') ?? '',
                    'm_regl' => LigneImportUtilitaire::montant(
                        LigneImportUtilitaire::cellule($lig, 'M_REGL') ?? '0',
                    ),
                    'titre' => LigneImportUtilitaire::cellule($lig, 'TITRE'),
                    'nom' => LigneImportUtilitaire::cellule($lig, 'NOM'),
                    'dat_regl' => LigneImportUtilitaire::cellule($lig, 'DAT_REGL'),
                ];
            }
            $ord = trim((string) ($n['ordonnance'] ?? ''));
            if ($ord !== '' && isset($setRap[$ord])) {
                continue;
            }
            $mt = Montant::normaliser((string) ($n['m_regl'] ?? '0'));
            $n['m_regl'] = $mt;
            $hors[] = $n;
            $total = bcadd($total, $mt, 2);
        }

        $totalRegl = (string) ($ctx['resultat']['stats']['total_reglements'] ?? '0');
        $part = bccomp($totalRegl, '0', 2) === 0
            ? '0.00'
            : bcmul(bcdiv($total, $totalRegl, 6), '100', 2);

        return ['hors' => $hors, 'total' => $total, 'part_pct' => $part];
    }

    /**
     * Chemin hybride : SQL GROUP BY Oracle + fusion LF/RAP/manuels/blocs PHP.
     *
     * @return array<string, mixed>
     */
    private function calculerDepuisAgreagats(
        Periode $periode,
        int $annee,
        PlageDates $plageEff,
        bool $force,
    ): array {
        $manques = [];
        $sources = [];
        $params = ExecutionDepensesParametres::defaut();
        $debutFr = $plageEff->debut->format('d/m/Y');
        $finFr = $plageEff->fin->format('d/m/Y');
        $mode = $params->titre2Courant;

        $cleBase = sprintf(
            'sof.ora.exec.agreg.%s.%s.%s',
            $plageEff->debut->format('Ymd'),
            $plageEff->fin->format('Ymd'),
            $mode,
        );

        $xrgvTitre = [];
        $xrgvMis = [];
        $xlopTitre = [];
        $xlopMis = [];

        try {
            // 4 GROUP BY en parallèle (workers console) — hors-ordos exclu (onglet dédié).
            $jobs = [];
            foreach (['exec-xrgv-tg', 'exec-xrgv-mp', 'exec-xlop-tg', 'exec-xlop-mp'] as $preset) {
                $argv = [
                    'sof:oracle:lire-preset',
                    $preset,
                    '--debut='.$plageEff->debutIso(),
                    '--fin='.$plageEff->finIso(),
                    '--mode='.$mode,
                ];
                if ($force) {
                    $argv[] = '--force';
                }
                $jobs[] = $argv;
            }
            $parallelOk = false;
            try {
                $this->extractionParallele->executer($jobs);
                $parallelOk = true;
            } catch (\Throwable $e) {
                $manques[] = 'Préchauffage agrégats parallèle : '.$e->getMessage();
            }
            $forceLocal = $force && !$parallelOk;

            $xrgvTitre = $this->oracleCache->obtenir(
                $cleBase.'.tg',
                fn (): array => $this->scriptPoolSof->extraireExecutionXrgvAgregTitreGnat($debutFr, $finFr, $mode),
                $forceLocal,
            );
            $xrgvMis = $this->oracleCache->obtenir(
                $cleBase.'.mp',
                fn (): array => $this->scriptPoolSof->extraireExecutionXrgvAgregMissionProg($debutFr, $finFr, $mode),
                $forceLocal,
            );
            $xlopTitre = $this->oracleCache->obtenir(
                $cleBase.'.ot',
                fn (): array => $this->scriptPoolSof->extraireExecutionXlopAgregTitreGnat($debutFr, $finFr, $annee),
                $forceLocal,
            );
            $xlopMis = $this->oracleCache->obtenir(
                $cleBase.'.om',
                fn (): array => $this->scriptPoolSof->extraireExecutionXlopAgregMissionProg($debutFr, $finFr, $annee),
                $forceLocal,
            );

            $nbX = 0;
            foreach ($xrgvTitre as $b) {
                $nbX += (int) ($b['nb_lignes'] ?? $b['NB_LIGNES'] ?? 0);
            }
            $nbO = 0;
            foreach ($xlopTitre as $b) {
                $nbO += (int) ($b['nb_lignes'] ?? $b['NB_LIGNES'] ?? 0);
            }
            $sources['dc-xrgv'] = [
                'nombre' => $nbX,
                'total' => null,
                'extrait_le' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'libelle' => 'XRGV agrégé (titre×g_nat)',
                'mode' => 'agregat',
            ];
            $sources['dc-xlop'] = [
                'nombre' => $nbO,
                'total' => null,
                'extrait_le' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'libelle' => 'XLOP agrégé (titre×g_nat)',
                'mode' => 'agregat',
            ];
        } catch (\Throwable $e) {
            $manques[] = 'Agrégats Oracle : '.$e->getMessage();
            $sources['dc-xrgv'] = ['nombre' => 0, 'erreur' => $e->getMessage()];
            $sources['dc-xlop'] = ['nombre' => 0, 'erreur' => $e->getMessage()];
        }

        $xrgvDisponible = empty($sources['dc-xrgv']['erreur'] ?? null);
        $xlopDisponible = empty($sources['dc-xlop']['erreur'] ?? null);

        $rapAnterieurs = [];
        $rapDisponible = false;
        $lotRap = $this->rapAnterieurLotRepository->trouverDernier($annee);
        if ($lotRap === null) {
            $manques[] = 'RAP antérieurs absents pour l’exercice.';
            $sources['rap_anterieurs'] = ['nombre' => 0, 'total' => '0.00', 'extrait_le' => null];
        } else {
            $rapDisponible = true;
            $totalRap = '0.00';
            foreach ($lotRap->getLignes() as $l) {
                $rapAnterieurs[] = [
                    'ordonnance' => $l->getOrdonnance(),
                    'exercice' => $l->getExercice(),
                    'mis' => $l->getMis(),
                    'prog' => $l->getProg(),
                    'titre' => $l->getTitre(),
                    'nature' => $l->getNature(),
                    'nat' => $l->getNature(),
                    'rap' => $l->getRap(),
                    'statut' => $l->getStatut()->value,
                ];
                $totalRap = bcadd($totalRap, $l->getRap(), 2);
            }
            $sources['rap_anterieurs'] = [
                'nombre' => count($rapAnterieurs),
                'total' => $totalRap,
                'extrait_le' => $lotRap->getImporteLe()->format(\DateTimeInterface::ATOM),
            ];
        }

        $lfDepenses = [];
        $lois = $this->loiFinancesRepository->listerParExercice($annee);
        $loi = ExecutionDotations::loiEnVigueur($lois);
        if ($loi === null) {
            $manques[] = 'Loi de finances absente.';
            $sources['lf'] = ['nombre' => 0, 'total' => '0.00', 'type' => null];
        } else {
            $totalLf = '0.00';
            foreach ($loi->getDepenses() as $d) {
                $row = [
                    'mission' => $d->getMission(),
                    'mis' => $d->getMission(),
                    'prog' => $d->getProg(),
                    'titre' => $d->getTitre(),
                    'nat' => $d->getNat(),
                    'montant' => $d->getMontant(),
                    'l_titre' => $d->getLTitre(),
                    'l_mis' => $d->getLMis(),
                    'l_prog' => $d->getLProg(),
                ];
                if (ExecutionDepensesCalcul::estLigneTotalLf($row)) {
                    continue;
                }
                $lfDepenses[] = $row;
                $nat = trim((string) $d->getNat());
                if ($nat === '' || $nat === '0' || $nat === '00') {
                    $totalLf = bcadd($totalLf, $d->getMontant(), 2);
                }
            }
            $sources['lf'] = [
                'nombre' => count($lfDepenses),
                'total' => $totalLf,
                'type' => $loi->getType()->value,
            ];
        }

        $manuels = $this->construireManuels($annee, (int) $plageEff->fin->format('n'), $params, $lfDepenses);
        $blocs = $this->construireBlocs($annee, $periode->getMois());

        $resultat = ExecutionDepensesCalcul::depuisAgregatsOracle(
            $annee,
            $xrgvTitre,
            $xrgvMis,
            $xlopTitre,
            $xlopMis,
            $rapAnterieurs,
            $lfDepenses,
            $manuels,
            $blocs,
            [], // hors-ordos chargé à la demande (onglet dédié)
            null,
            $params,
        );

        return [
            'periode_meta' => $this->metaPeriode($periode),
            'plage_meta' => [
                'debut' => $plageEff->debutIso(),
                'fin' => $plageEff->finIso(),
            ],
            'sources' => $sources,
            'manques' => $manques,
            'resultat' => $resultat,
            'xrgv_disponible' => $xrgvDisponible,
            'xlop_disponible' => $xlopDisponible,
            'rap_disponible' => $rapDisponible,
        ];
    }

    /**
     * @param list<string>              $manques
     * @param array<string, mixed>      $sources
     *
     * @return array{lignes: list<array<string, mixed>>, nombre: int, extrait_le: ?string}
     */
    private function lireOracleSafe(
        string $preset,
        PlageDates $plage,
        bool $force,
        array &$manques,
        array &$sources,
    ): array {
        try {
            $data = $this->oracleLecture->lireToutes($preset, $plage, $force);
            $total = '0.00';
            foreach ($data['lignes'] as $lig) {
                $brut = LigneImportUtilitaire::cellule($lig, 'M_REGL')
                    ?? LigneImportUtilitaire::cellule($lig, 'M_BRUT')
                    ?? '0';
                $total = bcadd($total, LigneImportUtilitaire::montant($brut), 2);
            }
            $sources[$preset] = [
                'nombre' => $data['nombre'],
                'total' => $total,
                'extrait_le' => $data['extrait_le'],
                'libelle' => $data['libelle'],
            ];

            return $data;
        } catch (\Throwable $e) {
            $manques[] = sprintf('Source %s : %s', $preset, $e->getMessage());
            $sources[$preset] = [
                'nombre' => 0,
                'total' => '0.00',
                'extrait_le' => null,
                'erreur' => $e->getMessage(),
            ];

            return ['lignes' => [], 'nombre' => 0, 'extrait_le' => null];
        }
    }

    /**
     * @param list<array<string, mixed>> $lfDepenses
     *
     * @return list<array<string, mixed>>
     */
    private function construireManuels(
        int $annee,
        int $moisFin,
        ExecutionDepensesParametres $params,
        array $lfDepenses,
    ): array {
        $out = [];
        try {
            $personnel = $this->depensesManuellesService->obtenir($annee, TypeGrille::PERSONNEL->value);
            $dette = $this->depensesManuellesService->obtenir($annee, TypeGrille::DETTE_BRUTE->value);
        } catch (\Throwable) {
            return $out;
        }

        $sommeLigne = static function (array $grille, string $codeLigne, int $moisFin): string {
            $total = '0.00';
            foreach ($grille['lignes'] ?? [] as $l) {
                if ((string) ($l['code'] ?? $l['id'] ?? '') !== $codeLigne
                    && (string) ($l['id'] ?? '') !== $codeLigne) {
                    continue;
                }
                $mois = $l['mois'] ?? [];
                for ($m = 1; $m <= $moisFin; ++$m) {
                    $total = bcadd($total, Montant::normaliser((string) ($mois[$m - 1] ?? $mois[$m] ?? '0')), 2);
                }
            }

            return $total;
        };

        // Intérêts : total charges financières — heuristique sur codes connus
        $interets = '0.00';
        foreach ($dette['lignes'] ?? [] as $l) {
            $id = (string) ($l['id'] ?? $l['code'] ?? '');
            $lib = mb_strtolower((string) ($l['libelle'] ?? ''));
            if (str_contains($lib, 'intérêt') || str_contains($lib, 'interet')
                || str_starts_with($id, 'D') || $id === 'l3') {
                $mois = $l['mois'] ?? [];
                for ($m = 1; $m <= $moisFin; ++$m) {
                    $interets = bcadd(
                        $interets,
                        Montant::normaliser((string) ($mois[$m - 1] ?? $mois[$m] ?? '0')),
                        2,
                    );
                }
            }
        }

        $pensions = $sommeLigne($personnel, 'l48', $moisFin);
        if (bccomp($pensions, '0', 2) === 0) {
            $pensions = $sommeLigne($personnel, '48', $moisFin);
        }
        $solde = $sommeLigne($personnel, 'l42', $moisFin);
        if (bccomp($solde, '0', 2) === 0) {
            // Somme lignes personnel si l42 absent
            foreach ($personnel['lignes'] ?? [] as $l) {
                $lib = mb_strtolower((string) ($l['libelle'] ?? ''));
                if (str_contains($lib, 'personnel') || str_contains($lib, 'solde') || str_contains($lib, 'monp')) {
                    $mois = $l['mois'] ?? [];
                    for ($m = 1; $m <= $moisFin; ++$m) {
                        $solde = bcadd(
                            $solde,
                            Montant::normaliser((string) ($mois[$m - 1] ?? $mois[$m] ?? '0')),
                            2,
                        );
                    }
                }
            }
        }

        for ($m = 1; $m <= $moisFin; ++$m) {
            if (bccomp($interets, '0', 2) > 0 && $m === 1) {
                // Montant cumulé réparti : une ligne par mois au prorata simple (égal)
            }
        }

        // Une ligne synthétique par type (cumul 1…moisFin) — le détail mensuel est dans les grilles.
        if (bccomp($interets, '0', 2) !== 0) {
            $out[] = $this->ligneManuelle(
                $params,
                'interets',
                $interets,
                $annee,
                $moisFin,
            );
        }
        if (bccomp($pensions, '0', 2) !== 0) {
            $out[] = $this->ligneManuelle($params, 'pensions', $pensions, $annee, $moisFin);
        }
        if (bccomp($solde, '0', 2) !== 0) {
            // Répartition prorata LF titre 2
            $lignesT2 = [];
            $sommeT2 = '0.00';
            foreach ($lfDepenses as $d) {
                $titre = ExecutionDotations::normaliserTitre((string) ($d['titre'] ?? ''));
                $nat = trim((string) ($d['nat'] ?? ''));
                if ($titre !== '2' || ($nat !== '' && $nat !== '0' && $nat !== '00')) {
                    continue;
                }
                $mt = Montant::normaliser((string) ($d['montant'] ?? '0'));
                if (bccomp($mt, '0', 2) === 0) {
                    continue;
                }
                $lignesT2[] = $d;
                $sommeT2 = bcadd($sommeT2, $mt, 2);
            }
            if ($lignesT2 === [] || bccomp($sommeT2, '0', 2) === 0) {
                $out[] = $this->ligneManuelle($params, 'solde', $solde, $annee, $moisFin);
            } else {
                $reste = $solde;
                $dernier = count($lignesT2) - 1;
                foreach ($lignesT2 as $i => $d) {
                    $part = $i === $dernier
                        ? $reste
                        : bcmul($solde, bcdiv(Montant::normaliser((string) $d['montant']), $sommeT2, 8), 2);
                    $reste = bcsub($reste, $part, 2);
                    $lig = $this->ligneManuelle($params, 'solde', $part, $annee, $moisFin);
                    $lig['mission'] = trim((string) ($d['mission'] ?? $d['mis'] ?? ''));
                    $lig['prog'] = trim((string) ($d['prog'] ?? ''));
                    $lig['mis'] = $lig['mission'];
                    $out[] = $lig;
                }
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function ligneManuelle(
        ExecutionDepensesParametres $p,
        string $type,
        string $montant,
        int $annee,
        int $mois,
    ): array {
        $jour = match ($type) {
            'interets' => $p->interetsJour,
            'pensions' => $p->pensionsJour,
            default => $p->soldeJour,
        };
        $base = match ($type) {
            'interets' => [
                'min' => $p->interetsMin,
                'mission' => $p->interetsMis,
                'prog' => $p->interetsProg,
                'titre' => $p->interetsTitre,
                'nat' => $p->interetsNat,
            ],
            'pensions' => [
                'min' => $p->pensionsMin,
                'mission' => $p->pensionsMis,
                'prog' => $p->pensionsProg,
                'titre' => $p->pensionsTitre,
                'nat' => $p->pensionsNat,
            ],
            default => [
                'min' => '',
                'mission' => '',
                'prog' => '',
                'titre' => $p->soldeTitre,
                'nat' => $p->soldeNat,
            ],
        };

        return array_merge($base, [
            'categ' => 'REG',
            'type' => 'EX',
            'ex' => (string) $annee,
            'm_regl' => Montant::normaliser($montant),
            'dat_regl' => sprintf('%04d-%02d-%02d', $annee, $mois, min($jour, 28)),
            'ordonnance' => 'MANUEL-'.$type,
            'manuel' => true,
            'est_ant' => false,
            'mis' => $base['mission'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function construireBlocs(int $annee, int $mois): array
    {
        $index = [];
        foreach ($this->montantMensuelRepository->listerParExercice($annee) as $m) {
            if ($m->getOrigine() === OrigineMontantMensuel::N1) {
                continue;
            }
            $code = $m->getRubriqueCode();
            $index[$code][$m->getMois()] = bcadd(
                $index[$code][$m->getMois()] ?? '0.00',
                $m->getMontant(),
                2,
            );
        }
        $cumul = static fn (array $codes): string => SrotAgregats::somme($index, $codes, $mois, true);

        return [
            'avances' => ['ex' => '0.00', 'ant' => '0.00', 'par_titre' => []],
            'cdel' => [
                'ex' => $cumul(SrotAgregats::codesCreditsDeleguesCourant()),
                'ant' => '0.00',
                'par_titre' => [],
            ],
            'agences' => [
                'ex' => $cumul(SrotAgregats::codesAgencesCourantTotaux()),
                'ant' => '0.00',
            ],
            'ajustements' => [
                'ex' => $cumul(SrotAgregats::codesAutresCourant()),
                'ant' => '0.00',
                'par_titre' => [],
            ],
            'tresorerie' => [],
        ];
    }

    private function plageEffective(Periode $periode, ?PlageDates $plage): PlageDates
    {
        if ($plage instanceof PlageDates) {
            $annee = (int) $plage->fin->format('Y');
            $debut = new \DateTimeImmutable(sprintf('%d-01-01', $annee));

            return new PlageDates($debut, $plage->fin, $plage->periode ?? $periode);
        }
        $annee = $periode->getExercice()->getAnnee();
        $fin = $periode->getDateSituation()
            ?? new \DateTimeImmutable(sprintf('%d-%02d-%02d', $annee, $periode->getMois(), 28));

        return new PlageDates(new \DateTimeImmutable(sprintf('%d-01-01', $annee)), $fin, $periode);
    }

    /**
     * @param list<array<string, mixed>> $lignes
     * @param array<string, mixed>       $extra
     *
     * @return array<string, mixed>
     */
    private function enveloppeEtat(array $ctx, string $mode, array $lignes, array $extra = []): array
    {
        return array_merge([
            'periode' => $ctx['periode_meta'],
            'plage' => $ctx['plage_meta'],
            'sources' => $ctx['sources'],
            'manques' => $ctx['manques'],
            'mode' => $mode,
            'blocage_publication' => false,
            'nb_restes_negatifs' => $ctx['resultat']['nb_restes_negatifs'],
            'stats' => $ctx['resultat']['stats'],
            'parametres' => $ctx['resultat']['parametres'],
            'note' => 'Calcul SPEC-EXECUTION-DEPENSES · Oracle live XRGV/XLOP · restes négatifs signalés sans blocage.',
            'lignes' => $lignes,
        ], $extra);
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function ecrireFeuille(
        XlsxWriter $writer,
        string $nom,
        array $lignes,
        bool $premiere = false,
    ): void {
        $sheet = $premiere
            ? $writer->getCurrentSheet()
            : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($nom);
        $cols = [
            'code', 'libelle', 'dotation', 'ordonne', 'pct_ord', 'regl_ex', 'pct_regl_ex',
            'restes_ex', 'instances_ant', 'regl_ant', 'pct_regl_ant', 'restes_ant', 'total_reglements',
        ];
        $writer->addRow(Row::fromValues($cols));
        foreach ($lignes as $l) {
            $vals = [];
            foreach ($cols as $c) {
                $vals[] = $l[$c] ?? '';
            }
            $writer->addRow(Row::fromValues($vals));
        }
    }

    /**
     * @param list<array<string, mixed>> $lignes
     * @param list<string>               $cols
     */
    private function ecrireFeuilleSimple(
        XlsxWriter $writer,
        string $nom,
        array $lignes,
        array $cols,
    ): void {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($nom);
        $writer->addRow(Row::fromValues($cols));
        foreach ($lignes as $l) {
            $vals = [];
            foreach ($cols as $c) {
                $vals[] = $l[$c] ?? '';
            }
            $writer->addRow(Row::fromValues($vals));
        }
    }

    /**
     * @param list<array<string, mixed>> $controles
     */
    private function ecrireFeuilleControles(XlsxWriter $writer, array $controles): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Controles');
        $writer->addRow(Row::fromValues(['code', 'niveau', 'message', 'detail']));
        foreach ($controles as $c) {
            $detail = $c['detail'] ?? '';
            if (is_array($detail)) {
                $detail = json_encode($detail, JSON_UNESCAPED_UNICODE);
            }
            $writer->addRow(Row::fromValues([
                $c['code'] ?? '',
                $c['niveau'] ?? '',
                $c['message'] ?? '',
                (string) $detail,
            ]));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function metaPeriode(Periode $p): array
    {
        return [
            'id' => $p->getId(),
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois' => $p->getMois(),
            'date_situation' => $p->getDateSituation()?->format('Y-m-d'),
        ];
    }

    private function exigerPeriode(?int $periodeId): Periode
    {
        if ($periodeId !== null && $periodeId > 0) {
            $p = $this->periodeRepository->find($periodeId);
            if (!$p instanceof Periode) {
                throw new DonneesInvalidesException(sprintf('Période #%d introuvable.', $periodeId));
            }

            return $p;
        }
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)->getQuery()->getResult();
        if ($periodes === []) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        return $periodes[0];
    }

    /** Lectures Oracle : pas de coupe PHP — on attend la réponse (défaut web = 30 s). */
    private function preparerRuntime(): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        @set_time_limit(0);
    }
}
