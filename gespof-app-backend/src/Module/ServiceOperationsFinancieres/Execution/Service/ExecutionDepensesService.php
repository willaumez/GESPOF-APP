<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleExtractionParallele;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageSnapshotLecteur;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Depenses\Avances\Service\TraitementAvancesService;
use App\Module\ServiceOperationsFinancieres\Execution\Support\EtatChaineExecution;
use App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Service\TraitementCreditsDeleguesService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesManuellesService;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\NatureAjustement;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCalcul;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCatalogue;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesOracleMapper;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesParametres;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDotations;
use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\LoiFinancesRepository;
use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\RapAnterieurLotRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Srot\Repository\OperationAjustementRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Service\SrotSituationService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
use App\Shared\Exception\DonneesInvalidesException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Exécution des dépenses — SPEC-EXECUTION-DEPENSES (prévaut sur §10.2).
 * Chemin détail dc-xrgv/dc-xlop par défaut (SOF_EXEC_AGREG=0).
 */
class ExecutionDepensesService implements ResetInterface
{
    /** @var array<string, mixed>|null */
    private ?array $cacheResultat = null;

    private ?string $cacheCle = null;

    /** Le résultat mémorisé vient d'un recalcul après Actualiser (pas du cache partagé). */
    private bool $cacheRecalcule = false;

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly LoiFinancesRepository $loiFinancesRepository,
        private readonly RapAnterieurLotRepository $rapAnterieurLotRepository,
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly DepensesManuellesService $depensesManuellesService,
        private readonly OperationAjustementRepository $operationAjustementRepository,
        private readonly RapProductionService $rapProductionService,
        private readonly SrotSituationService $srotSituationService,
        private readonly FlechageDeterministeService $flechageDeterministe,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly OracleExtractionParallele $extractionParallele,
        private readonly PageSnapshotLecteur $pageSnapshotLecteur,
        private readonly TraitementCreditsDeleguesService $creditsDelegues,
        private readonly TraitementAvancesService $avances,
        #[Autowire('%sof.execution.agregat_oracle%')]
        private readonly bool $utiliserAgreagatOracle = false,
    ) {
    }

    /**
     * Oublie le calcul mémorisé dans cette instance. Appelé entre deux messages Messenger
     * (kernel.reset) et avant un recalcul après lecture Oracle (PageMetierBridge) : un worker
     * vit jusqu'à une heure et synchronise la même page plusieurs fois.
     */
    public function reset(): void
    {
        $this->cacheResultat = null;
        $this->cacheCle = null;
        $this->cacheRecalcule = false;
    }

    /**
     * @return array<string, mixed>
     */
    public function sources(?int $periodeId, ?PlageDates $plage, bool $force = false, bool $sansInstantane = false): array
    {
        if (!$force && !$sansInstantane && ($snap = $this->snapshotPart($plage, 'sources')) !== null) {
            return $snap;
        }
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force, $sansInstantane);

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
    public function parTitres(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false, bool $sansInstantane = false): array
    {
        if (!$force && !$sansInstantane && ($snap = $this->snapshotPart($plage, 'titres')) !== null) {
            return $snap;
        }
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force, $sansInstantane);

        return $this->enveloppeEtat($ctx, 'titre', $ctx['resultat']['titres']);
    }

    /**
     * @return array<string, mixed>
     */
    public function parTitresNatures(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false, bool $sansInstantane = false): array
    {
        if (!$force && !$sansInstantane && ($snap = $this->snapshotPart($plage, 'titres_natures')) !== null) {
            return $snap;
        }
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force, $sansInstantane);

        return $this->enveloppeEtat($ctx, 'titre_nature', $ctx['resultat']['titres_natures']);
    }

    /**
     * @return array<string, mixed>
     */
    public function parMissions(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false, bool $sansInstantane = false): array
    {
        if (!$force && !$sansInstantane && ($snap = $this->snapshotPart($plage, 'missions')) !== null) {
            return $snap;
        }
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force, $sansInstantane);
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
     * @return array<string, mixed>|null
     */
    private function snapshotPart(?PlageDates $plage, string $cle): ?array
    {
        if (!$plage instanceof PlageDates) {
            return null;
        }
        $payload = $this->pageSnapshotLecteur->payloadOk(SofPageOracleCatalogue::EXECUTION_DEPENSES, $plage);
        if ($payload === null || !isset($payload[$cle]) || !\is_array($payload[$cle])) {
            return null;
        }

        /** @var array<string, mixed> $part */
        $part = $payload[$cle];

        return $part;
    }

    public function controles(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false, bool $sansInstantane = false): array
    {
        if (!$force && !$sansInstantane && ($snap = $this->snapshotPart($plage, 'controles')) !== null) {
            return $snap;
        }

        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force, $sansInstantane);

        return [
            'periode' => $ctx['periode_meta'],
            'plage' => $ctx['plage_meta'],
            'sources' => $ctx['sources'],
            'manques' => $ctx['manques'],
            'nb_restes_negatifs' => $ctx['resultat']['nb_restes_negatifs'],
            'blocage_publication' => $this->aControleBloquant($ctx['resultat']['controles'] ?? []),
            'chaines' => $ctx['resultat']['chaines'] ?? [],
            'controles' => $ctx['resultat']['controles'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $controles
     */
    public function aControleBloquant(array $controles): bool
    {
        foreach ($controles as $c) {
            if (strtoupper((string) ($c['niveau'] ?? '')) === 'BLOQUANT') {
                return true;
            }
        }

        return false;
    }

    /**
     * Snapshot complet pour production figée (Messenger).
     *
     * @return array<string, mixed>
     */
    public function snapshotProduction(?int $periodeId = null, ?PlageDates $plage = null, bool $force = false): array
    {
        $ctx = $this->chargerEtCalculer($periodeId, $plage, $force);
        $r = $ctx['resultat'];

        return [
            'periode' => $ctx['periode_meta'],
            'plage' => $ctx['plage_meta'],
            'sources' => $ctx['sources'],
            'manques' => $ctx['manques'],
            'parametres' => $r['parametres'] ?? [],
            'stats' => $r['stats'] ?? [],
            'titres' => $r['titres'] ?? [],
            'titres_natures' => $r['titres_natures'] ?? [],
            'missions' => $r['missions'] ?? [],
            'hors_ordonnances_stats' => [
                'nombre' => $r['stats']['hors_nb'] ?? 0,
                'total' => $r['stats']['hors_total'] ?? '0.00',
                'part_pct' => $r['stats']['hors_part_pct'] ?? '0.00',
            ],
            'controles' => $r['controles'] ?? [],
            'blocage_production' => $this->aControleBloquant($r['controles'] ?? []),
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

        $src = $r['export_sources'] ?? [];
        $this->ecrireFeuille($writer, 'Titre', $r['titres'], true);
        $this->ecrireFeuille($writer, 'Titre_Nature', $r['titres_natures']);
        $this->ecrireFeuille($writer, 'Mission_Programme', $r['missions']['lignes']);
        $this->ecrireFeuilleSimple($writer, 'Ordonnances', $src['ordonnances'] ?? [], [
            'ordonnance', 'ex', 'tit', 'titre', 'mis', 'prog', 'nat', 'm_brut', 'g_nat',
        ]);
        $this->ecrireFeuilleSimple($writer, 'Règlements', $src['reglements'] ?? [], [
            'ordonnance', 'ex', 'titre', 'mission', 'prog', 'nat', 'm_regl', 'dat_regl',
            'g_nat', 'statut_ordo', 'statut_rap', 'est_manuel',
        ]);
        $this->ecrireFeuilleSimple($writer, 'Autres Règlements', $r['hors_ordonnances'], [
            'ordonnance', 'dat_regl', 'nom', 'titre', 'm_regl',
        ]);
        $this->ecrireFeuilleSimple($writer, 'Autres Ordonnances', $r['autres_ordonnances'] ?? [], [
            'ordonnance', 'ex', 'tit', 'mis', 'prog', 'nat', 'm_brut',
        ]);
        $this->ecrireFeuilleSimple($writer, 'RAP antérieurs', $src['rap_anterieurs'] ?? [], [
            'ordonnance', 'exercice', 'mis', 'prog', 'titre', 'nat', 'rap', 'statut',
        ]);
        $this->ecrireFeuilleSimple($writer, 'LF', $src['lf'] ?? [], [
            'mission', 'prog', 'titre', 'nat', 'montant', 'l_mis', 'l_prog', 'l_titre',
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
    private function chargerEtCalculer(?int $periodeId, ?PlageDates $plage, bool $force, bool $recalcul = false): array
    {
        $this->preparerRuntime();
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $plageEff = $this->plageEffective($periode, $plage);
        $empreinte = $this->empreinteSources($annee, $periode);
        $cle = sprintf(
            '%d|%s|%s|%s',
            $periode->getId() ?? 0,
            $plageEff->debutIso(),
            $plageEff->finIso(),
            $empreinte,
        );
        if (!$force && $this->cacheCle === $cle && $this->cacheResultat !== null
            && (!$recalcul || $this->cacheRecalcule)) {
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
                $avertissements = [];

                // XRGV ∥ XLOP (workers console) puis lecture cache.
                try {
                    $this->oracleLecture->prechauffer(['dc-xrgv', 'dc-xlop'], $plageEff, $force);
                } catch (\Throwable $e) {
                    $manques[] = 'Préchauffage Oracle parallèle : '.$e->getMessage();
                }

                $xrgv = $this->lireOracleSafe('dc-xrgv', $plageEff, false, $manques, $sources);
                $xlop = $this->lireOracleSafe('dc-xlop', $plageEff, false, $manques, $sources);
                $this->enrichirSourceFr($sources, 'dc-xrgv', 'Règlements (XRGV)', '/sof/imports/extractions');
                $this->enrichirSourceFr($sources, 'dc-xlop', 'Ordonnances visées (XLOP)', '/sof/imports/extractions');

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

                $rapPack = $this->chargerRapAnterieurs($annee);
                $rapAnterieurs = $rapPack['lignes'];
                $rapDisponible = $rapPack['disponible'];
                $sources['rap_anterieurs'] = $rapPack['source'];
                if (!$rapDisponible) {
                    $manques[] = 'RAP antérieurs absents pour l’exercice.';
                }
                foreach ($rapPack['avertissements'] as $a) {
                    $avertissements[] = $a;
                }

                $lfDepenses = [];
                $lois = $this->loiFinancesRepository->listerParExercice($annee);
                $loi = ExecutionDotations::loiEnVigueur($lois);
                if ($loi === null) {
                    $manques[] = 'Loi de finances absente.';
                    $sources['lf'] = [
                        'libelle' => 'Loi de finances',
                        'nombre' => 0,
                        'total' => '0.00',
                        'type' => null,
                        'extrait_le' => null,
                        'lien' => '/sof/parametrage/loi-finances',
                    ];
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
                        'libelle' => 'Loi de finances',
                        'nombre' => count($lfDepenses),
                        'total' => $totalLf,
                        'type' => $loi->getType()->value,
                        'extrait_le' => null,
                        'lien' => null,
                    ];
                }

                $params = ExecutionDepensesParametres::defaut();
                $manuels = $this->construireManuels($annee, (int) $plageEff->fin->format('n'), $params, $lfDepenses);
                if ($manuels === []) {
                    $manques[] = 'Dépenses manuelles (IMPUTATIONS l3/l42/l48) absentes ou nulles.';
                }
                $blocs = $this->construireBlocs($annee, $periode->getMois(), $periode->getId());
                $totauxSrot = $this->totauxSrotPeriode($periode);

                $resultat = ExecutionDepensesCalcul::calculer(
                    $annee,
                    $reglements,
                    $ordonnances,
                    $rapAnterieurs,
                    $lfDepenses,
                    $manuels,
                    $blocs,
                    $totauxSrot,
                    $params,
                );
                $resultat = self::avecEtatDesChaines($blocs, $resultat);
                foreach ($avertissements as $av) {
                    $resultat['controles'][] = [
                        'code' => $av['code'],
                        'niveau' => $av['niveau'],
                        'message' => $av['message'],
                        'detail' => $av['detail'] ?? null,
                    ];
                }
                // Conserver les sources brutes pour export 10 feuilles.
                $resultat['export_sources'] = [
                    'ordonnances' => $ordonnances,
                    'reglements' => $resultat['lignes_normalisees'] ?? [],
                    'rap_anterieurs' => $rapAnterieurs,
                    'lf' => $lfDepenses,
                ];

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
            // Recalcul après Actualiser : le cache partagé (30 min) date d'avant l'extraction.
            $force || $recalcul,
        );
        $this->cacheCle = $cle;
        $this->cacheResultat = $out;
        $this->cacheRecalcule = $recalcul;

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
        $blocs = $this->construireBlocs($annee, $periode->getMois(), $periode->getId());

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
        $resultat = self::avecEtatDesChaines($blocs, $resultat);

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
            $imputations = $this->depensesManuellesService->obtenir($annee, TypeGrille::IMPUTATIONS->value);
        } catch (\Throwable) {
            return $out;
        }

        $moisLigne = static function (array $grille, string $codeLigne, int $mois): string {
            foreach ($grille['lignes'] ?? [] as $l) {
                $code = (string) ($l['code'] ?? '');
                $id = (string) ($l['id'] ?? '');
                if ($code !== $codeLigne && $id !== $codeLigne && $code !== substr($codeLigne, 1)) {
                    continue;
                }
                $moisArr = $l['mois'] ?? [];

                return Montant::normaliser((string) ($moisArr[$mois - 1] ?? $moisArr[$mois] ?? '0'));
            }

            return '0.00';
        };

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

        for ($m = 1; $m <= $moisFin; ++$m) {
            $interets = $moisLigne($imputations, 'l3', $m);
            $solde = $moisLigne($imputations, 'l42', $m);
            $pensions = $moisLigne($imputations, 'l48', $m);

            if (bccomp($interets, '0', 2) !== 0) {
                $out[] = $this->ligneManuelle($params, 'interets', $interets, $annee, $m);
            }
            if (bccomp($pensions, '0', 2) !== 0) {
                $out[] = $this->ligneManuelle($params, 'pensions', $pensions, $annee, $m);
            }
            if (bccomp($solde, '0', 2) === 0) {
                continue;
            }
            if ($lignesT2 === [] || bccomp($sommeT2, '0', 2) === 0) {
                $out[] = $this->ligneManuelle($params, 'solde', $solde, $annee, $m);
                continue;
            }
            $reste = $solde;
            $dernier = count($lignesT2) - 1;
            foreach ($lignesT2 as $i => $d) {
                $part = $i === $dernier
                    ? $reste
                    : bcmul($solde, bcdiv(Montant::normaliser((string) $d['montant']), $sommeT2, 8), 2);
                $reste = bcsub($reste, $part, 2);
                $lig = $this->ligneManuelle($params, 'solde', $part, $annee, $m);
                $lig['mission'] = trim((string) ($d['mission'] ?? $d['mis'] ?? ''));
                $lig['prog'] = trim((string) ($d['prog'] ?? ''));
                $lig['mis'] = $lig['mission'];
                $out[] = $lig;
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
            'ordonnance' => 'MANUEL-'.$type.'-'.$mois,
            'manuel' => true,
            'est_manuel' => true,
            'est_ant' => false,
            'mis' => $base['mission'],
        ]);
    }

    /**
     * @return array{
     *   lignes: list<array<string, mixed>>,
     *   disponible: bool,
     *   source: array<string, mixed>,
     *   avertissements: list<array<string, mixed>>
     * }
     */
    private function chargerRapAnterieurs(int $annee): array
    {
        $cible = sprintf('%d-12-31', $annee - 1);
        $dateCible = new \DateTimeImmutable($cible);
        $avertissements = [];

        // (a) Production RAP brut 31/12/N-1
        try {
            $pack = $this->rapProductionService->lignesBrutActives($annee - 1, $dateCible);
            if (($pack['lignes'] ?? []) !== []) {
                $lignes = [];
                $total = '0.00';
                foreach ($pack['lignes'] as $cols) {
                    $ord = trim((string) ($cols['ORDONNANCE'] ?? $cols['ordonnance'] ?? ''));
                    $rap = Montant::normaliser((string) ($cols['RAP'] ?? $cols['rap'] ?? $cols['M_RAP'] ?? '0'));
                    $lignes[] = [
                        'ordonnance' => $ord,
                        'exercice' => (string) ($cols['EX'] ?? $cols['exercice'] ?? ($annee - 1)),
                        'mis' => (string) ($cols['MIS'] ?? $cols['mis'] ?? ''),
                        'prog' => (string) ($cols['PROG'] ?? $cols['prog'] ?? ''),
                        'titre' => (string) ($cols['TIT'] ?? $cols['titre'] ?? $cols['TITRE'] ?? ''),
                        'nature' => (string) ($cols['NAT'] ?? $cols['nature'] ?? ''),
                        'nat' => (string) ($cols['NAT'] ?? $cols['nature'] ?? ''),
                        'rap' => $rap,
                        'statut' => (string) ($cols['STATUT'] ?? $cols['statut'] ?? 'CRN'),
                    ];
                    $total = bcadd($total, $rap, 2);
                }
                $prod = $pack['production'] ?? [];
                $dateValeur = (string) ($prod['date_fin'] ?? $prod['dateFin'] ?? $cible);

                return [
                    'lignes' => $lignes,
                    'disponible' => true,
                    'source' => [
                        'libelle' => 'RAP antérieurs (production brut)',
                        'nombre' => count($lignes),
                        'total' => $total,
                        'extrait_le' => $prod['produit_le'] ?? $prod['produitLe'] ?? null,
                        'date_valeur' => $dateValeur,
                        'origine' => 'production_brut',
                        'lien' => null,
                    ],
                    'avertissements' => $dateValeur !== $cible ? [[
                        'code' => 'RAP_DATE_VALEUR',
                        'niveau' => 'AVERTISSEMENT',
                        'message' => sprintf(
                            'Date de valeur RAP antérieurs %s ≠ 31/12/%d.',
                            $dateValeur,
                            $annee - 1,
                        ),
                        'detail' => ['date_valeur' => $dateValeur, 'attendue' => $cible],
                    ]] : [],
                ];
            }
        } catch (\Throwable) {
            // repli import
        }

        $lotRap = $this->rapAnterieurLotRepository->trouverDernier($annee);
        if ($lotRap === null) {
            return [
                'lignes' => [],
                'disponible' => false,
                'source' => [
                    'libelle' => 'RAP antérieurs',
                    'nombre' => 0,
                    'total' => '0.00',
                    'extrait_le' => null,
                    'date_valeur' => null,
                    'origine' => null,
                    'lien' => '/sof/parametrage/rap-anterieurs',
                ],
                'avertissements' => [],
            ];
        }

        $lignes = [];
        $totalRap = '0.00';
        foreach ($lotRap->getLignes() as $l) {
            $lignes[] = [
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

        // Import : date de valeur conventionnelle 31/12/N-1 (pas stockée sur le lot).
        $avertissements[] = [
            'code' => 'RAP_DATE_VALEUR',
            'niveau' => 'AVERTISSEMENT',
            'message' => sprintf(
                'RAP antérieurs issus de l’import (date de valeur attendue 31/12/%d non vérifiable sur le lot).',
                $annee - 1,
            ),
            'detail' => ['origine' => 'import', 'attendue' => $cible],
        ];

        return [
            'lignes' => $lignes,
            'disponible' => true,
            'source' => [
                'libelle' => 'RAP antérieurs (import)',
                'nombre' => count($lignes),
                'total' => $totalRap,
                'extrait_le' => $lotRap->getImporteLe()->format(\DateTimeInterface::ATOM),
                'date_valeur' => $cible,
                'origine' => 'import',
                'lien' => null,
            ],
            'avertissements' => $avertissements,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function construireBlocs(int $annee, int $mois, ?int $periodeId = null): array
    {
        $index = $this->montantMensuelRepository->index($annee, SensMontantCompte::DEPENSE, OrigineMontantMensuel::SROT);
        $cumul = static fn (array $codes): string => SrotAgregats::somme($index, $codes, $mois, true);

        // Avances au budget : bloc de la chaîne du mois (lots IG 4701-5 et 4706-1), par titre budgétaire.
        $avances = $this->blocAvances($annee, $mois);
        // Crédits délégués : bloc de la chaîne du mois (janvier au mois affiché), par titre et exercice.
        $cdel = $this->blocCreditsDelegues($annee, $mois);

        // Variante en vigueur à la fin du mois affiché (même règle que le fléchage des lignes).
        $compat = $this->flechageDeterministe->compatExcel(
            (new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->modify('last day of this month'),
        );
        $agcEx = $cumul($compat ? ['AJ', 'L'] : ['AJ']);
        $agcAnt = $cumul(['L']);

        $ajust = $this->agregerAjustements($annee, $mois);

        $tresorerie = [];
        foreach (ExecutionDepensesCatalogue::TRESORERIE_LIGNES as $code => [$groupe, $lib]) {
            $regl = $cumul([$code]);
            $tresorerie[] = [
                'code' => $code,
                'groupe' => $groupe,
                'libelle' => $groupe.' · '.$lib,
                'regl_ex' => $regl,
                'regl_ant' => '0.00',
                'dotation' => '0.00',
                'ordonne' => '0.00',
            ];
        }

        return [
            'avances' => $avances,
            'cdel' => $cdel,
            'agences' => ['ex' => $agcEx, 'ant' => $agcAnt],
            'ajustements' => $ajust,
            'tresorerie' => $tresorerie,
        ];
    }

    /**
     * Bloc de la chaîne des avances, avec l'état de la chaîne (mois non calculés).
     *
     * @return array<string, mixed>
     */
    private function blocAvances(int $annee, int $mois): array
    {
        return $this->blocDeChaine(
            fn (): array => $this->avances->blocExecution($annee, $mois),
            fn (): array => $this->avances->moisCalcules($annee),
            'avances', 'Avances au budget', '/sof/depenses/avances/traitement', $annee, $mois,
        );
    }

    /**
     * Bloc de la chaîne des crédits délégués, avec l'état de la chaîne (mois non calculés).
     *
     * @return array<string, mixed>
     */
    private function blocCreditsDelegues(int $annee, int $mois): array
    {
        return $this->blocDeChaine(
            fn (): array => $this->creditsDelegues->blocExecution($annee, $mois),
            fn (): array => $this->creditsDelegues->moisCalcules($annee),
            'cdel', 'Crédits délégués', '/sof/depenses/credits-delegues/traitement', $annee, $mois,
        );
    }

    /**
     * @param callable(): array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>} $bloc
     * @param callable(): list<int>                                                                            $moisCalcules
     *
     * @return array<string, mixed>
     */
    private function blocDeChaine(callable $bloc, callable $moisCalcules, string $cle, string $libelle, string $lien, int $annee, int $mois): array
    {
        try {
            $valeurs = $bloc();
            $manquants = EtatChaineExecution::moisNonCalcules($moisCalcules(), $mois);
        } catch (\Throwable) {
            // Chaîne illisible : bloc vide, et tous les mois signalés plutôt qu'un 0 muet.
            $valeurs = ['ex' => '0.00', 'ant' => '0.00', 'par_titre' => []];
            $manquants = range(1, max(1, $mois));
        }

        return $valeurs + ['chaine' => EtatChaineExecution::etat($cle, $libelle, $lien, $manquants, $annee)];
    }

    /**
     * États des chaînes lues par l'exécution, et un contrôle pour chacune qui n'est pas calculée.
     *
     * @param array<string, mixed> $blocs
     * @param array<string, mixed> $resultat
     *
     * @return array<string, mixed>
     */
    private static function avecEtatDesChaines(array $blocs, array $resultat): array
    {
        $resultat['chaines'] = [];
        foreach (['avances', 'cdel'] as $nom) {
            $etat = $blocs[$nom]['chaine'] ?? null;
            if (!\is_array($etat)) {
                continue;
            }
            $resultat['chaines'][] = $etat;
            $controle = EtatChaineExecution::controle($etat);
            if ($controle !== null) {
                $resultat['controles'][] = $controle;
            }
        }

        return $resultat;
    }

    /**
     * @return array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>}
     */
    private function agregerAjustements(int $annee, int $mois): array
    {
        $ex = '0.00';
        $ant = '0.00';
        $parTitre = [];
        $exclus = ['D1', 'AI', 'L', 'AJ'];
        foreach ($this->operationAjustementRepository->listerParExercice($annee, NatureAjustement::DEPENSE) as $op) {
            if ($op->getPeriode()->getMois() > $mois) {
                continue;
            }
            $code = trim($op->getCodeAjustement());
            $srot = trim((string) ($op->getCodeSrot() ?? ''));
            if (\in_array($code, $exclus, true) || \in_array($srot, $exclus, true)) {
                continue;
            }
            $mt = Montant::normaliser($op->getMontant());
            $titre = $this->titreDepuisCodeAjustement($code, $op->getPeriode()->getMois() <= $mois);
            // Heuristique antérieur : codes groupe antérieurs / période N-1 non applicable — mapping prompt.
            $mapEx = ExecutionDepensesCatalogue::AJUST_EX_TITRE;
            $mapAnt = ExecutionDepensesCatalogue::AJUST_ANT_TITRE;
            $estAnt = false;
            $groupe = $this->groupeNomenclature($code);
            if ($groupe !== null && isset($mapAnt[$groupe]) && !isset($mapEx[$groupe])) {
                $estAnt = true;
                $titre = $mapAnt[$groupe];
            } elseif ($groupe !== null && isset($mapEx[$groupe])) {
                $titre = $mapEx[$groupe];
            }
            if ($titre === null || $titre === '' || $titre === '0') {
                continue;
            }
            if (!isset($parTitre[$titre])) {
                $parTitre[$titre] = ['ex' => '0.00', 'ant' => '0.00'];
            }
            if ($estAnt) {
                $ant = bcadd($ant, $mt, 2);
                $parTitre[$titre]['ant'] = bcadd($parTitre[$titre]['ant'], $mt, 2);
            } else {
                $ex = bcadd($ex, $mt, 2);
                $parTitre[$titre]['ex'] = bcadd($parTitre[$titre]['ex'], $mt, 2);
            }
        }

        return ['ex' => $ex, 'ant' => $ant, 'par_titre' => $parTitre];
    }

    private function groupeNomenclature(string $code): ?int
    {
        if (preg_match('/^(\d+)/', trim($code), $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    private function titreDepuisCodeAjustement(string $code, bool $exercice): ?string
    {
        $g = $this->groupeNomenclature($code);
        if ($g === null) {
            return null;
        }
        $map = $exercice
            ? ExecutionDepensesCatalogue::AJUST_EX_TITRE
            : ExecutionDepensesCatalogue::AJUST_ANT_TITRE;

        return $map[$g] ?? null;
    }

    /**
     * @return array{total_regl_ex_srot: string, total_regl_ant_srot: string, total_reglements_srot: string, rubriques_non_reprises: list<string>}|null
     */
    private function totauxSrotPeriode(Periode $periode): ?array
    {
        try {
            $sit = $this->srotSituationService->situation($periode->getId());
            $tot = $sit['totaux_controles']['total_reglements'] ?? null;
            if ($tot === null) {
                return null;
            }
            // Découpage approximatif : C (dépenses budg.) / D (trésorerie) via totaux_controles.
            $c = Montant::normaliser((string) ($sit['totaux_controles']['c'] ?? '0'));
            $d = Montant::normaliser((string) ($sit['totaux_controles']['d'] ?? '0'));

            return [
                'total_regl_ex_srot' => bcadd($c, $d, 2),
                'total_regl_ant_srot' => '0.00',
                'total_reglements_srot' => Montant::normaliser((string) $tot),
                'rubriques_non_reprises' => [],
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function empreinteSources(int $annee, Periode $periode): string
    {
        $parts = [];
        try {
            $imp = $this->depensesManuellesService->obtenir($annee, TypeGrille::IMPUTATIONS->value);
            $sum = '0.00';
            foreach ($imp['lignes'] ?? [] as $l) {
                $code = (string) ($l['code'] ?? '');
                if (!\in_array($code, ['l3', 'l42', 'l48'], true)) {
                    continue;
                }
                foreach ($l['mois'] ?? [] as $mt) {
                    $sum = bcadd($sum, Montant::normaliser((string) $mt), 2);
                }
            }
            $parts[] = 'imp:'.$sum;
        } catch (\Throwable) {
            $parts[] = 'imp:0';
        }
        $lot = $this->rapAnterieurLotRepository->trouverDernier($annee);
        $parts[] = 'rap:'.($lot?->getId() ?? 0).':'.($lot?->getTotalRap() ?? '0');
        $lois = $this->loiFinancesRepository->listerParExercice($annee);
        $loi = ExecutionDotations::loiEnVigueur($lois);
        $parts[] = 'lf:'.($loi?->getId() ?? 0).':'.($loi?->getType()->value ?? '');

        return substr(hash('sha256', implode('|', $parts)), 0, 16);
    }

    /**
     * @param array<string, mixed> $sources
     */
    private function enrichirSourceFr(array &$sources, string $cle, string $libelle, string $lien): void
    {
        if (!isset($sources[$cle]) || !\is_array($sources[$cle])) {
            $sources[$cle] = [
                'libelle' => $libelle,
                'nombre' => 0,
                'total' => '0.00',
                'extrait_le' => null,
                'lien' => $lien,
                'erreur' => 'Source manquante',
            ];

            return;
        }
        $sources[$cle]['libelle'] = $libelle;
        if (!empty($sources[$cle]['erreur'])) {
            $sources[$cle]['lien'] = $lien;
        } else {
            $sources[$cle]['lien'] = null;
        }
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
            'blocage_publication' => $this->aControleBloquant($ctx['resultat']['controles'] ?? []),
            'nb_restes_negatifs' => $ctx['resultat']['nb_restes_negatifs'],
            'stats' => $ctx['resultat']['stats'],
            'parametres' => $ctx['resultat']['parametres'],
            'chaines' => $ctx['resultat']['chaines'] ?? [],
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
