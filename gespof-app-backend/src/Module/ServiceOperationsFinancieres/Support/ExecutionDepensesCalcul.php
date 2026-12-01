<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support;

/**
 * Calcul unique d'exécution des dépenses — SPEC-EXECUTION-DEPENSES §3–§4.
 * Entrées normalisées (tableaux) ; bcmath scale 2 ; aucun arrondi intermédiaire.
 */
final class ExecutionDepensesCalcul
{
    private const TITRES = [
        '1' => 'Titre 1 · Charges financières de la dette',
        '2' => 'Titre 2 · Dépenses de personnel',
        '3' => 'Titre 3 · Biens et services',
        '4' => 'Titre 4 · Transferts',
        '5' => 'Titre 5 · Investissements',
        '6' => 'Titre 6 · Autres dépenses',
    ];

    /** Grandes natures connues par titre (SPEC §4.1) — complétées par les données. */
    private const G_NAT_REF = [
        '1' => [67],
        '2' => [66],
        '3' => [60, 61, 66],
        '4' => [63, 64],
        '5' => [20, 21, 22, 23, 24, 26],
        '6' => [65],
    ];

    /**
     * @param list<array<string, mixed>> $reglements   lignes XRGV (déjà ou non dédoublonnées)
     * @param list<array<string, mixed>> $ordonnances  lignes XLOP
     * @param list<array<string, mixed>> $rapAnterieurs
     * @param list<array<string, mixed>> $lfDepenses   sans ligne Total
     * @param list<array<string, mixed>> $manuels      règlements synthétiques §3.3
     * @param array{
     *   avances?: array{ex: string, ant: string, par_titre?: array<string, array{ex?: string, ant?: string}>},
     *   cdel?: array{ex: string, ant: string, par_titre?: array<string, array{ex?: string, ant?: string}>},
     *   agences?: array{ex: string, ant: string},
     *   ajustements?: array{ex: string, ant: string, par_titre?: array<string, array{ex?: string, ant?: string}>},
     *   tresorerie?: list<array{code: string, libelle: string, regl_ex: string, regl_ant?: string, dotation?: string, ordonne?: string}>
     * } $blocs
     * @param array{total_regl_ex_srot?: string, total_regl_ant_srot?: string}|null $totauxSrot
     *
     * @return array<string, mixed>
     */
    public static function calculer(
        int $annee,
        array $reglements,
        array $ordonnances,
        array $rapAnterieurs,
        array $lfDepenses,
        array $manuels = [],
        array $blocs = [],
        ?array $totauxSrot = null,
        ?ExecutionDepensesParametres $params = null,
    ): array {
        $params ??= ExecutionDepensesParametres::defaut();

        $retenus = self::filtrerReglements($reglements, $annee, $params);
        foreach ($manuels as $m) {
            $retenus[] = $m;
        }

        $setOrdo = [];
        foreach ($ordonnances as $o) {
            $ord = trim((string) ($o['ordonnance'] ?? ''));
            if ($ord !== '') {
                $setOrdo[$ord] = true;
            }
        }
        $setRap = [];
        foreach ($rapAnterieurs as $r) {
            $ord = trim((string) ($r['ordonnance'] ?? ''));
            if ($ord !== '') {
                $setRap[$ord] = true;
            }
        }

        $hors = [];
        $totalRegl = '0.00';
        $totalHors = '0.00';
        foreach ($retenus as &$lig) {
            $ord = trim((string) ($lig['ordonnance'] ?? ''));
            $lig['statut_ordo'] = $ord !== '' && isset($setOrdo[$ord]);
            $lig['statut_rap'] = $ord !== '' && isset($setRap[$ord]);
            $mt = Montant::normaliser((string) ($lig['m_regl'] ?? $lig['montant'] ?? '0'));
            $lig['m_regl'] = $mt;
            $totalRegl = bcadd($totalRegl, $mt, 2);
            if ($ord === '' || (!isset($setOrdo[$ord]) && !isset($setRap[$ord]))) {
                $lig['hors_rap_ordo'] = true;
                $totalHors = bcadd($totalHors, $mt, 2);
                $hors[] = $lig;
            } else {
                $lig['hors_rap_ordo'] = false;
            }
        }
        unset($lig);

        $part = bccomp($totalRegl, '0', 2) === 0
            ? '0.00'
            : bcmul(bcdiv($totalHors, $totalRegl, 6), '100', 2);

        $lf = self::indexerLf($lfDepenses);
        $titresNatures = self::etatTitresNatures($annee, $retenus, $ordonnances, $rapAnterieurs, $lf);
        $titres = self::etatParTitres($titresNatures, $blocs);
        $missions = self::etatMissions($annee, $retenus, $ordonnances, $rapAnterieurs, $lf, $blocs);
        $controles = self::controles(
            $reglements,
            $retenus,
            $ordonnances,
            $rapAnterieurs,
            $lf,
            $missions,
            $titres,
            $blocs,
            $totauxSrot,
        );

        return [
            'annee' => $annee,
            'parametres' => ['titre2_courant' => $params->titre2Courant],
            'stats' => [
                'reglements_bruts' => count($reglements),
                'reglements_retenus' => count($retenus),
                'ordonnances' => count($ordonnances),
                'rap_anterieurs' => count($rapAnterieurs),
                'hors_nb' => count($hors),
                'hors_total' => $totalHors,
                'hors_part_pct' => $part,
                'total_reglements' => $totalRegl,
            ],
            'titres_natures' => $titresNatures,
            'titres' => $titres,
            'missions' => $missions,
            'hors_ordonnances' => $hors,
            'controles' => $controles,
            'blocage_publication' => false,
            'nb_restes_negatifs' => self::compterRestesNegatifs($titresNatures),
            'mode' => 'detail',
        ];
    }

    /**
     * Chemin hybride : buckets Oracle (XRGV/XLOP GROUP BY) + LF/RAP/manuels/blocs PHP.
     *
     * @param list<array<string, mixed>> $xrgvTitreGnat     TITRE, G_NAT, REGL_EX, REGL_ANT
     * @param list<array<string, mixed>> $xrgvMissionProg   MISSION, PROG, REGL_EX, REGL_ANT
     * @param list<array<string, mixed>> $xlopTitreGnat     TITRE, G_NAT, ORDONNE
     * @param list<array<string, mixed>> $xlopMissionProg   MISSION, PROG, ORDONNE
     * @param list<array<string, mixed>> $rapAnterieurs
     * @param list<array<string, mixed>> $lfDepenses
     * @param list<array<string, mixed>> $manuels
     * @param array<string, mixed>       $blocs
     * @param list<array<string, mixed>> $horsOrdonnances   détail déjà filtré (anti XLOP ; RAP encore à appliquer)
     * @param array{total_regl_ex_srot?: string, total_regl_ant_srot?: string}|null $totauxSrot
     *
     * @return array<string, mixed>
     */
    public static function depuisAgregatsOracle(
        int $annee,
        array $xrgvTitreGnat,
        array $xrgvMissionProg,
        array $xlopTitreGnat,
        array $xlopMissionProg,
        array $rapAnterieurs,
        array $lfDepenses,
        array $manuels = [],
        array $blocs = [],
        array $horsOrdonnances = [],
        ?array $totauxSrot = null,
        ?ExecutionDepensesParametres $params = null,
    ): array {
        $params ??= ExecutionDepensesParametres::defaut();
        $lf = self::indexerLf($lfDepenses);

        $retenusTitre = self::synthetiserReglementsTitreGnat($xrgvTitreGnat, $annee);
        foreach ($manuels as $m) {
            $retenusTitre[] = $m;
        }
        $ordoTitre = self::synthetiserOrdonnancesTitreGnat($xlopTitreGnat, $annee);
        $titresNatures = self::etatTitresNatures($annee, $retenusTitre, $ordoTitre, $rapAnterieurs, $lf);
        $titres = self::etatParTitres($titresNatures, $blocs);

        $retenusMis = self::synthetiserReglementsMissionProg($xrgvMissionProg, $annee);
        foreach ($manuels as $m) {
            $retenusMis[] = $m;
        }
        $ordoMis = self::synthetiserOrdonnancesMissionProg($xlopMissionProg, $annee);
        $missions = self::etatMissions($annee, $retenusMis, $ordoMis, $rapAnterieurs, $lf, $blocs);

        $setRap = [];
        foreach ($rapAnterieurs as $r) {
            $ord = trim((string) ($r['ordonnance'] ?? ''));
            if ($ord !== '') {
                $setRap[$ord] = true;
            }
        }

        $hors = [];
        $totalHors = '0.00';
        $totalRegl = '0.00';
        foreach ($retenusTitre as $lig) {
            $totalRegl = bcadd($totalRegl, Montant::normaliser((string) ($lig['m_regl'] ?? '0')), 2);
        }
        foreach ($horsOrdonnances as $h) {
            $ord = trim((string) ($h['ordonnance'] ?? ''));
            if ($ord !== '' && isset($setRap[$ord])) {
                continue;
            }
            $mt = Montant::normaliser((string) ($h['m_regl'] ?? $h['montant'] ?? '0'));
            $h['m_regl'] = $mt;
            $h['hors_rap_ordo'] = true;
            $hors[] = $h;
            $totalHors = bcadd($totalHors, $mt, 2);
        }
        foreach ($retenusTitre as &$lig) {
            $lig['hors_rap_ordo'] = false;
        }
        unset($lig);
        foreach ($hors as $h) {
            $retenusTitre[] = $h;
        }

        $part = bccomp($totalRegl, '0', 2) === 0
            ? '0.00'
            : bcmul(bcdiv($totalHors, $totalRegl, 6), '100', 2);

        $nbLignesXrgv = 0;
        foreach ($xrgvTitreGnat as $b) {
            $nbLignesXrgv += (int) ($b['nb_lignes'] ?? $b['NB_LIGNES'] ?? 0);
        }
        $nbLignesXlop = 0;
        foreach ($xlopTitreGnat as $b) {
            $nbLignesXlop += (int) ($b['nb_lignes'] ?? $b['NB_LIGNES'] ?? 0);
        }

        $controles = self::controles(
            $xrgvTitreGnat === [] ? [] : [['ok' => true]],
            $retenusTitre,
            $ordoTitre,
            $rapAnterieurs,
            $lf,
            $missions,
            $titres,
            $blocs,
            $totauxSrot,
        );

        return [
            'annee' => $annee,
            'parametres' => ['titre2_courant' => $params->titre2Courant],
            'stats' => [
                'reglements_bruts' => $nbLignesXrgv,
                'reglements_retenus' => $nbLignesXrgv + count($manuels),
                'ordonnances' => $nbLignesXlop,
                'rap_anterieurs' => count($rapAnterieurs),
                'hors_nb' => count($hors),
                'hors_total' => $totalHors,
                'hors_part_pct' => $part,
                'total_reglements' => $totalRegl,
            ],
            'titres_natures' => $titresNatures,
            'titres' => $titres,
            'missions' => $missions,
            'hors_ordonnances' => $hors,
            'controles' => $controles,
            'blocage_publication' => false,
            'nb_restes_negatifs' => self::compterRestesNegatifs($titresNatures),
            'mode' => 'agregat_oracle',
        ];
    }

    /**
     * @param list<array<string, mixed>> $buckets
     *
     * @return list<array<string, mixed>>
     */
    private static function synthetiserReglementsTitreGnat(array $buckets, int $annee): array
    {
        $out = [];
        foreach ($buckets as $b) {
            $titre = ExecutionDotations::normaliserTitre((string) ($b['titre'] ?? $b['TITRE'] ?? ''));
            $gNat = (int) ($b['g_nat'] ?? $b['G_NAT'] ?? 0);
            $nat = $gNat > 0 ? (string) ($gNat * 10000) : '0';
            $ex = Montant::normaliser((string) ($b['regl_ex'] ?? $b['REGL_EX'] ?? '0'));
            $ant = Montant::normaliser((string) ($b['regl_ant'] ?? $b['REGL_ANT'] ?? '0'));
            if (bccomp($ex, '0', 2) > 0) {
                $out[] = [
                    'categ' => 'REG',
                    'type' => 'EX',
                    'ex' => (string) $annee,
                    'titre' => $titre,
                    'nat' => $nat,
                    'g_nat' => $gNat,
                    'm_regl' => $ex,
                    'est_ant' => false,
                    'mission' => '?',
                    'prog' => '?',
                    'ordonnance' => 'AGREG-EX-'.$titre.'-'.$gNat,
                ];
            }
            if (bccomp($ant, '0', 2) > 0) {
                $out[] = [
                    'categ' => 'REG',
                    'type' => 'ANT',
                    'ex' => (string) ($annee - 1),
                    'titre' => $titre,
                    'nat' => $nat,
                    'g_nat' => $gNat,
                    'm_regl' => $ant,
                    'est_ant' => true,
                    'mission' => '?',
                    'prog' => '?',
                    'ordonnance' => 'AGREG-ANT-'.$titre.'-'.$gNat,
                ];
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $buckets
     *
     * @return list<array<string, mixed>>
     */
    private static function synthetiserReglementsMissionProg(array $buckets, int $annee): array
    {
        $out = [];
        foreach ($buckets as $b) {
            $mis = trim((string) ($b['mission'] ?? $b['MISSION'] ?? '')) ?: '?';
            $prog = trim((string) ($b['prog'] ?? $b['PROG'] ?? '')) ?: '?';
            $ex = Montant::normaliser((string) ($b['regl_ex'] ?? $b['REGL_EX'] ?? '0'));
            $ant = Montant::normaliser((string) ($b['regl_ant'] ?? $b['REGL_ANT'] ?? '0'));
            if (bccomp($ex, '0', 2) > 0) {
                $out[] = [
                    'categ' => 'REG',
                    'type' => 'EX',
                    'ex' => (string) $annee,
                    'titre' => '3',
                    'nat' => '605200',
                    'm_regl' => $ex,
                    'est_ant' => false,
                    'mission' => $mis,
                    'mis' => $mis,
                    'prog' => $prog,
                    'ordonnance' => 'AGREG-EX-'.$mis.'-'.$prog,
                ];
            }
            if (bccomp($ant, '0', 2) > 0) {
                $out[] = [
                    'categ' => 'REG',
                    'type' => 'ANT',
                    'ex' => (string) ($annee - 1),
                    'titre' => '3',
                    'nat' => '605200',
                    'm_regl' => $ant,
                    'est_ant' => true,
                    'mission' => $mis,
                    'mis' => $mis,
                    'prog' => $prog,
                    'ordonnance' => 'AGREG-ANT-'.$mis.'-'.$prog,
                ];
            }
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $buckets
     *
     * @return list<array<string, mixed>>
     */
    private static function synthetiserOrdonnancesTitreGnat(array $buckets, int $annee): array
    {
        $out = [];
        foreach ($buckets as $b) {
            $titre = ExecutionDotations::normaliserTitre((string) ($b['titre'] ?? $b['TITRE'] ?? ''));
            $gNat = (int) ($b['g_nat'] ?? $b['G_NAT'] ?? 0);
            $mt = Montant::normaliser((string) ($b['ordonne'] ?? $b['ORDONNE'] ?? '0'));
            if (bccomp($mt, '0', 2) === 0) {
                continue;
            }
            $out[] = [
                'ex' => $annee,
                'tit' => $titre,
                'titre' => $titre,
                'nat' => $gNat > 0 ? (string) ($gNat * 10000) : '0',
                'm_brut' => $mt,
                'mis' => '?',
                'prog' => '?',
                'ordonnance' => 'AGREG-ORDO-'.$titre.'-'.$gNat,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $buckets
     *
     * @return list<array<string, mixed>>
     */
    private static function synthetiserOrdonnancesMissionProg(array $buckets, int $annee): array
    {
        $out = [];
        foreach ($buckets as $b) {
            $mis = trim((string) ($b['mission'] ?? $b['MISSION'] ?? '')) ?: '?';
            $prog = trim((string) ($b['prog'] ?? $b['PROG'] ?? '')) ?: '?';
            $mt = Montant::normaliser((string) ($b['ordonne'] ?? $b['ORDONNE'] ?? '0'));
            if (bccomp($mt, '0', 2) === 0) {
                continue;
            }
            $out[] = [
                'ex' => $annee,
                'tit' => '3',
                'titre' => '3',
                'nat' => '605200',
                'm_brut' => $mt,
                'mis' => $mis,
                'prog' => $prog,
                'ordonnance' => 'AGREG-ORDO-'.$mis.'-'.$prog,
            ];
        }

        return $out;
    }

    /**
     * Règle titre 2 courant — SPEC §3.2.
     */
    public static function garderTitre2Courant(?string $nat, string $mode): bool
    {
        if ($mode === 'script') {
            return false;
        }
        $n = (int) preg_replace('/\D+/', '', (string) $nat);
        if ($n <= 0) {
            return false;
        }
        $floor = intdiv($n, 1000);

        return in_array($floor, [669, 663], true) || in_array($n, [661103, 661107], true);
    }

    public static function gNat(?string $nat): int
    {
        $n = (int) preg_replace('/\D+/', '', (string) $nat);

        return $n > 0 ? intdiv($n, 10000) : 0;
    }

    public static function pct(string $num, string $den): ?string
    {
        if (bccomp($den, '0', 2) === 0) {
            return null;
        }

        return bcmul(bcdiv($num, $den, 6), '100', 2);
    }

    /**
     * Règlements retenus (REG, titre 2, dédup CleDoublonXrgv) — API comparaison.
     *
     * @param list<array<string, mixed>> $reglements
     *
     * @return list<array<string, mixed>>
     */
    public static function retenusReglements(
        array $reglements,
        int $annee,
        ?ExecutionDepensesParametres $params = null,
    ): array {
        return self::filtrerReglements(
            $reglements,
            $annee,
            $params ?? ExecutionDepensesParametres::defaut(),
            true,
        );
    }

    /**
     * Même filtre métier sans dédup (aligné SQL agrégé Oracle lean).
     *
     * @param list<array<string, mixed>> $reglements
     *
     * @return list<array<string, mixed>>
     */
    public static function retenusReglementsSansDedup(
        array $reglements,
        int $annee,
        ?ExecutionDepensesParametres $params = null,
    ): array {
        return self::filtrerReglements(
            $reglements,
            $annee,
            $params ?? ExecutionDepensesParametres::defaut(),
            false,
        );
    }

    /**
     * @param list<array<string, mixed>> $reglements
     *
     * @return list<array<string, mixed>>
     */
    private static function filtrerReglements(
        array $reglements,
        int $annee,
        ExecutionDepensesParametres $params,
        bool $dedup = true,
    ): array {
        $vus = [];
        $out = [];
        foreach ($reglements as $r) {
            if (!empty($r['est_doublon']) || !empty($r['doublon'])) {
                continue;
            }
            if ($dedup) {
                $cle = $r['cle_doublon'] ?? CleDoublonXrgv::calculer($r);
                if ($cle !== null) {
                    if (isset($vus[$cle])) {
                        continue;
                    }
                    $vus[$cle] = true;
                }
            }
            $categ = strtoupper(trim((string) ($r['categ'] ?? '')));
            if ($categ !== '' && $categ !== 'REG') {
                continue;
            }
            $titre = ExecutionDotations::normaliserTitre(
                (string) ($r['titre'] ?? $r['tit'] ?? ''),
            );
            $type = strtoupper(trim((string) ($r['type'] ?? $r['type_1'] ?? 'EX')));
            $estAnt = str_contains($type, 'ANT')
                || ((int) ($r['ex'] ?? $annee) !== $annee);
            if ($titre === '2' && !$estAnt) {
                if (!self::garderTitre2Courant(
                    (string) ($r['nat'] ?? ''),
                    $params->titre2Courant,
                )) {
                    continue;
                }
            }
            $r['titre'] = $titre;
            $r['type'] = $type;
            $r['est_ant'] = $estAnt;
            $r['g_nat'] = self::gNat((string) ($r['nat'] ?? ''));
            $r['mission'] = trim((string) ($r['mission'] ?? $r['mis'] ?? ''));
            $r['prog'] = trim((string) ($r['prog'] ?? ''));
            $out[] = $r;
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lf
     *
     * @return array{
     *   par_titre: array<string, string>,
     *   par_titre_00: array<string, string>,
     *   par_mission_prog: array<string, string>,
     *   lignes_titre2: list<array{mis: string, prog: string, montant: string}>
     * }
     */
    private static function indexerLf(array $lf): array
    {
        $parTitre = [];
        $parTitre00 = [];
        $parMp = [];
        $titre2 = [];
        foreach ($lf as $d) {
            if (self::estLigneTotalLf($d)) {
                continue;
            }
            $titre = ExecutionDotations::normaliserTitre((string) ($d['titre'] ?? ''));
            $mt = Montant::normaliser((string) ($d['montant'] ?? '0'));
            $nat = trim((string) ($d['nat'] ?? '0'));
            $parTitre[$titre] = bcadd($parTitre[$titre] ?? '0.00', $mt, 2);
            // Dotation au niveau titre = lignes NAT 0 / « 00 »
            if ($nat === '' || $nat === '0' || $nat === '00') {
                $parTitre00[$titre] = bcadd($parTitre00[$titre] ?? '0.00', $mt, 2);
            }
            $mis = trim((string) ($d['mission'] ?? $d['mis'] ?? ''));
            $prog = trim((string) ($d['prog'] ?? ''));
            if ($mis !== '' || $prog !== '') {
                $cle = ($mis !== '' ? $mis : '?').'|'.($prog !== '' ? $prog : '?');
                $parMp[$cle] = bcadd($parMp[$cle] ?? '0.00', $mt, 2);
            }
            if ($titre === '2' && ($nat === '' || $nat === '0' || $nat === '00')) {
                $titre2[] = [
                    'mis' => $mis,
                    'prog' => $prog,
                    'montant' => $mt,
                ];
            }
        }
        // Si aucune ligne 00, la dotation titre = somme toutes natures
        foreach ($parTitre as $t => $mt) {
            if (!isset($parTitre00[$t])) {
                $parTitre00[$t] = $mt;
            }
        }

        return [
            'par_titre' => $parTitre00,
            'par_titre_00' => $parTitre00,
            'par_mission_prog' => $parMp,
            'lignes_titre2' => $titre2,
        ];
    }

    /**
     * @param array<string, mixed> $d
     */
    public static function estLigneTotalLf(array $d): bool
    {
        foreach (['libelle', 'l_titre', 'l_mis', 'l_prog', 'titre', 'mission'] as $k) {
            $v = mb_strtolower(trim((string) ($d[$k] ?? '')));
            if ($v === 'total' || str_starts_with($v, 'total ')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $retenus
     * @param list<array<string, mixed>> $ordonnances
     * @param list<array<string, mixed>> $rapAnterieurs
     * @param array<string, mixed>       $lf
     *
     * @return list<array<string, mixed>>
     */
    private static function etatTitresNatures(
        int $annee,
        array $retenus,
        array $ordonnances,
        array $rapAnterieurs,
        array $lf,
    ): array {
        /** @var array<string, array<string, mixed>> $agg */
        $agg = [];
        $ensure = static function (string $titre, int $gNat, string $libelle) use (&$agg): void {
            $cle = $titre.'|'.$gNat;
            if (!isset($agg[$cle])) {
                $agg[$cle] = self::ligneVide($cle, $titre, $gNat, $libelle, 'budget');
            }
        };

        foreach (self::TITRES as $tKey => $lib) {
            $t = (string) $tKey;
            $ensure($t, 0, $lib.' · 00');
            $agg[$t.'|0']['dotation'] = $lf['par_titre'][$t] ?? '0.00';
            foreach (self::G_NAT_REF[$t] ?? [] as $gn) {
                $ensure($t, $gn, sprintf('%s · G_NAT %d', $lib, $gn));
            }
        }

        foreach ($ordonnances as $o) {
            $ex = (int) ($o['ex'] ?? $annee);
            if ($ex !== $annee) {
                continue;
            }
            $titre = ExecutionDotations::normaliserTitre((string) ($o['tit'] ?? $o['titre'] ?? ''));
            if (!isset(self::TITRES[$titre])) {
                continue;
            }
            $gNat = self::gNat((string) ($o['nat'] ?? ''));
            $ensure($titre, $gNat, sprintf('%s · G_NAT %d', self::TITRES[$titre], $gNat));
            $mt = Montant::normaliser((string) ($o['m_brut'] ?? '0'));
            $agg[$titre.'|'.$gNat]['ordonne'] = bcadd($agg[$titre.'|'.$gNat]['ordonne'], $mt, 2);
        }

        foreach ($retenus as $r) {
            $titre = ExecutionDotations::normaliserTitre((string) ($r['titre'] ?? ''));
            if (!isset(self::TITRES[$titre])) {
                continue;
            }
            $gNat = (int) ($r['g_nat'] ?? self::gNat((string) ($r['nat'] ?? '')));
            $ensure($titre, $gNat, sprintf('%s · G_NAT %d', self::TITRES[$titre], $gNat));
            $mt = (string) $r['m_regl'];
            $manuel = !empty($r['manuel']);
            if ($manuel) {
                // Manuels : ordonnancé + règlements EX
                $agg[$titre.'|'.$gNat]['ordonne'] = bcadd($agg[$titre.'|'.$gNat]['ordonne'], $mt, 2);
            }
            if (!empty($r['est_ant'])) {
                $agg[$titre.'|'.$gNat]['regl_ant'] = bcadd($agg[$titre.'|'.$gNat]['regl_ant'], $mt, 2);
            } else {
                $agg[$titre.'|'.$gNat]['regl_ex'] = bcadd($agg[$titre.'|'.$gNat]['regl_ex'], $mt, 2);
            }
        }

        foreach ($rapAnterieurs as $r) {
            $titre = ExecutionDotations::normaliserTitre((string) ($r['titre'] ?? $r['tit'] ?? ''));
            if (!isset(self::TITRES[$titre])) {
                continue;
            }
            $gNat = self::gNat((string) ($r['nature'] ?? $r['nat'] ?? ''));
            $ensure($titre, $gNat, sprintf('%s · G_NAT %d', self::TITRES[$titre], $gNat));
            $mt = Montant::normaliser((string) ($r['rap'] ?? $r['montant'] ?? '0'));
            $agg[$titre.'|'.$gNat]['instances_ant'] = bcadd(
                $agg[$titre.'|'.$gNat]['instances_ant'],
                $mt,
                2,
            );
        }

        $lignes = [];
        foreach (array_keys(self::TITRES) as $tKey) {
            $t = (string) $tKey;
            $lignesTitre = array_filter(
                $agg,
                static fn (array $row): bool => (string) $row['titre'] === $t,
            );
            uasort(
                $lignesTitre,
                static fn (array $a, array $b): int => ((int) $a['g_nat']) <=> ((int) $b['g_nat']),
            );
            foreach ($lignesTitre as $row) {
                $lignes[] = self::finaliserLigne($row);
            }
        }
        $lignes[] = self::finaliserLigne(self::totaliser($lignes, 'TOTAL', 'Total général', 1));

        return $lignes;
    }

    /**
     * @param list<array<string, mixed>> $titresNatures
     * @param array<string, mixed>       $blocs
     *
     * @return list<array<string, mixed>>
     */
    private static function etatParTitres(array $titresNatures, array $blocs): array
    {
        /** @var array<string, array<string, mixed>> $parTitre */
        $parTitre = [];
        foreach ($titresNatures as $l) {
            if (($l['code'] ?? '') === 'TOTAL' || ($l['bloc'] ?? '') !== 'budget') {
                continue;
            }
            $t = (string) $l['titre'];
            if (!isset(self::TITRES[$t])) {
                continue;
            }
            if (!isset($parTitre[$t])) {
                $parTitre[$t] = self::ligneVide($t, $t, null, self::TITRES[$t], 'budget');
            }
            // Dotation / instances = état 4.1 (ligne 00 pour dotation, somme G_NAT pour le reste)
            if ((int) ($l['g_nat'] ?? -1) === 0) {
                $parTitre[$t]['dotation'] = bcadd($parTitre[$t]['dotation'], (string) $l['dotation'], 2);
            }
            $parTitre[$t]['ordonne'] = bcadd($parTitre[$t]['ordonne'], (string) $l['ordonne'], 2);
            $parTitre[$t]['regl_ex'] = bcadd($parTitre[$t]['regl_ex'], (string) $l['regl_ex'], 2);
            $parTitre[$t]['regl_ant'] = bcadd($parTitre[$t]['regl_ant'], (string) $l['regl_ant'], 2);
            $parTitre[$t]['instances_ant'] = bcadd(
                $parTitre[$t]['instances_ant'],
                (string) $l['instances_ant'],
                2,
            );
        }

        // §4.3 : Ordonnancé / Règl.Ex += règlements exercice des blocs avances, CDEL, ajustements
        foreach (['avances', 'cdel', 'ajustements'] as $nom) {
            $bloc = $blocs[$nom] ?? null;
            if (!is_array($bloc)) {
                continue;
            }
            foreach ($bloc['par_titre'] ?? [] as $t => $vals) {
                $t = ExecutionDotations::normaliserTitre((string) $t);
                if (!isset($parTitre[$t])) {
                    continue;
                }
                $ex = Montant::normaliser((string) ($vals['ex'] ?? '0'));
                $ant = Montant::normaliser((string) ($vals['ant'] ?? '0'));
                $parTitre[$t]['ordonne'] = bcadd($parTitre[$t]['ordonne'], $ex, 2);
                $parTitre[$t]['regl_ex'] = bcadd($parTitre[$t]['regl_ex'], $ex, 2);
                $parTitre[$t]['regl_ant'] = bcadd($parTitre[$t]['regl_ant'], $ant, 2);
            }
        }

        $lignes = [];
        foreach (array_keys(self::TITRES) as $tKey) {
            $t = (string) $tKey;
            if (!isset($parTitre[$t])) {
                $parTitre[$t] = self::ligneVide($t, $t, null, self::TITRES[$t], 'budget');
            }
            $lignes[] = self::finaliserLigne($parTitre[$t]);
        }
        $totalTitres = self::finaliserLigne(
            self::totaliser($lignes, 'TOTAL_TITRES', 'Total titres', 1),
        );
        $lignes[] = $totalTitres;

        $agcEx = Montant::normaliser((string) (($blocs['agences'] ?? [])['ex'] ?? '0'));
        $agcAnt = Montant::normaliser((string) (($blocs['agences'] ?? [])['ant'] ?? '0'));
        $agc = self::ligneVide('AGC', 'AGC', null, 'Agences comptables', 'complement');
        $agc['ordonne'] = $agcEx;
        $agc['regl_ex'] = $agcEx;
        $agc['regl_ant'] = $agcAnt;
        $lignes[] = self::finaliserLigne($agc);

        $budg = self::ligneVide('TOTAL_BUDGET', 'TOTAL', null, 'TOTAL DES DEPENSES BUDGETAIRES', 'total');
        $budg['dotation'] = (string) $totalTitres['dotation'];
        $budg['ordonne'] = bcadd((string) $totalTitres['ordonne'], $agcEx, 2);
        $budg['regl_ex'] = bcadd((string) $totalTitres['regl_ex'], $agcEx, 2);
        $budg['regl_ant'] = bcadd((string) $totalTitres['regl_ant'], $agcAnt, 2);
        $budg['instances_ant'] = (string) $totalTitres['instances_ant'];
        $lignes[] = self::finaliserLigne($budg);

        foreach ($blocs['tresorerie'] ?? [] as $tr) {
            $row = self::ligneVide(
                (string) ($tr['code'] ?? 'TRES'),
                (string) ($tr['code'] ?? 'TRES'),
                null,
                (string) ($tr['libelle'] ?? 'Trésorerie'),
                'tresorerie',
            );
            $row['dotation'] = Montant::normaliser((string) ($tr['dotation'] ?? '0'));
            $row['ordonne'] = Montant::normaliser((string) ($tr['ordonne'] ?? $tr['dotation'] ?? '0'));
            $row['regl_ex'] = Montant::normaliser((string) ($tr['regl_ex'] ?? '0'));
            $row['regl_ant'] = Montant::normaliser((string) ($tr['regl_ant'] ?? '0'));
            $lignes[] = self::finaliserLigne($row);
        }

        return $lignes;
    }

    /**
     * @param list<array<string, mixed>> $retenus
     * @param list<array<string, mixed>> $ordonnances
     * @param list<array<string, mixed>> $rapAnterieurs
     * @param array<string, mixed>       $lf
     * @param array<string, mixed>       $blocs
     *
     * @return array{lignes: list<array<string, mixed>>, hors_lf: list<string>}
     */
    private static function etatMissions(
        int $annee,
        array $retenus,
        array $ordonnances,
        array $rapAnterieurs,
        array $lf,
        array $blocs,
    ): array {
        /** @var array<string, array<string, mixed>> $agg */
        $agg = [];
        $lfKeys = $lf['par_mission_prog'] ?? [];
        foreach ($lfKeys as $cle => $mt) {
            [$mis, $prog] = array_pad(explode('|', (string) $cle, 2), 2, '?');
            $agg[$cle] = self::ligneVide(
                $cle,
                '',
                null,
                sprintf('%s · %s', $mis, $prog),
                'budget',
            );
            $agg[$cle]['mission'] = $mis;
            $agg[$cle]['prog'] = $prog;
            $agg[$cle]['dotation'] = $mt;
        }

        $ensure = static function (string $mis, string $prog) use (&$agg): string {
            $mis = $mis !== '' ? $mis : '?';
            $prog = $prog !== '' ? $prog : '?';
            $cle = $mis.'|'.$prog;
            if (!isset($agg[$cle])) {
                $agg[$cle] = self::ligneVide($cle, '', null, sprintf('%s · %s', $mis, $prog), 'budget');
                $agg[$cle]['mission'] = $mis;
                $agg[$cle]['prog'] = $prog;
            }

            return $cle;
        };

        foreach ($ordonnances as $o) {
            if ((int) ($o['ex'] ?? $annee) !== $annee) {
                continue;
            }
            $cle = $ensure(
                trim((string) ($o['mis'] ?? $o['mission'] ?? '')),
                trim((string) ($o['prog'] ?? '')),
            );
            $agg[$cle]['ordonne'] = bcadd(
                $agg[$cle]['ordonne'],
                Montant::normaliser((string) ($o['m_brut'] ?? '0')),
                2,
            );
        }
        foreach ($retenus as $r) {
            $cle = $ensure(
                trim((string) ($r['mission'] ?? $r['mis'] ?? '')),
                trim((string) ($r['prog'] ?? '')),
            );
            $mt = (string) $r['m_regl'];
            if (!empty($r['manuel'])) {
                $agg[$cle]['ordonne'] = bcadd($agg[$cle]['ordonne'], $mt, 2);
            }
            if (!empty($r['est_ant'])) {
                $agg[$cle]['regl_ant'] = bcadd($agg[$cle]['regl_ant'], $mt, 2);
            } else {
                $agg[$cle]['regl_ex'] = bcadd($agg[$cle]['regl_ex'], $mt, 2);
            }
        }
        foreach ($rapAnterieurs as $r) {
            $cle = $ensure(
                trim((string) ($r['mis'] ?? $r['mission'] ?? '')),
                trim((string) ($r['prog'] ?? '')),
            );
            $agg[$cle]['instances_ant'] = bcadd(
                $agg[$cle]['instances_ant'],
                Montant::normaliser((string) ($r['rap'] ?? '0')),
                2,
            );
        }

        $horsLf = [];
        foreach (array_keys($agg) as $cle) {
            if (!isset($lfKeys[$cle])) {
                $horsLf[] = $cle;
            }
        }

        // Sous-totaux par mission
        $parMission = [];
        foreach ($agg as $row) {
            $m = (string) ($row['mission'] ?? '?');
            $parMission[$m][] = $row;
        }
        ksort($parMission);
        $lignes = [];
        foreach ($parMission as $mis => $rows) {
            usort(
                $rows,
                static fn (array $a, array $b): int => strcmp((string) $a['prog'], (string) $b['prog']),
            );
            foreach ($rows as $row) {
                $lignes[] = self::finaliserLigne($row);
            }
            $lignes[] = self::finaliserLigne(
                self::totaliser($rows, 'MIS_'.$mis, 'Sous-total mission '.$mis, 1),
            );
        }

        // Blocs en pied
        foreach (
            [
                'avances' => 'Avances au budget',
                'cdel' => 'Crédits délégués',
                'agences' => 'Agences comptables',
                'ajustements' => 'Ajustements budgétaires',
            ] as $key => $lib
        ) {
            $b = $blocs[$key] ?? null;
            if (!is_array($b)) {
                continue;
            }
            $row = self::ligneVide(strtoupper($key), '', null, $lib, 'complement');
            $row['regl_ex'] = Montant::normaliser((string) ($b['ex'] ?? '0'));
            $row['ordonne'] = $row['regl_ex'];
            $row['regl_ant'] = Montant::normaliser((string) ($b['ant'] ?? '0'));
            $lignes[] = self::finaliserLigne($row);
        }

        return ['lignes' => $lignes, 'hors_lf' => $horsLf];
    }

    /**
     * @param list<array<string, mixed>> $reglementsBruts
     * @param list<array<string, mixed>> $retenus
     * @param list<array<string, mixed>> $ordonnances
     * @param list<array<string, mixed>> $rapAnterieurs
     * @param array<string, mixed>       $lf
     * @param array{lignes: list<array<string, mixed>>, hors_lf: list<string>} $missions
     * @param list<array<string, mixed>> $titres
     * @param array<string, mixed>       $blocs
     * @param array<string, mixed>|null  $totauxSrot
     *
     * @return list<array<string, mixed>>
     */
    private static function controles(
        array $reglementsBruts,
        array $retenus,
        array $ordonnances,
        array $rapAnterieurs,
        array $lf,
        array $missions,
        array $titres,
        array $blocs,
        ?array $totauxSrot,
    ): array {
        $out = [];
        $add = static function (
            string $code,
            string $niveau,
            string $message,
            mixed $detail = null,
        ) use (&$out): void {
            $out[] = [
                'code' => $code,
                'niveau' => $niveau,
                'message' => $message,
                'detail' => $detail,
            ];
        };

        if ($reglementsBruts === []) {
            $add('SRC_XRGV', 'BLOQUANT', 'Source règlements (dc-xrgv) absente.');
        }
        if ($ordonnances === []) {
            $add('SRC_XLOP', 'BLOQUANT', 'Source ordonnances visées (dc-xlop) absente.');
        }
        if ($rapAnterieurs === []) {
            $add('SRC_RAP_ANT', 'BLOQUANT', 'RAP antérieurs absents.');
        }
        if (($lf['par_titre'] ?? []) === []) {
            $add('SRC_LF', 'BLOQUANT', 'Loi de finances (dépenses) absente.');
        }
        foreach ($missions['hors_lf'] as $cle) {
            $add('HORS_LF', 'AVERTISSEMENT', 'Couple mission×programme hors LF.', $cle);
        }
        $nbNeg = self::compterRestesNegatifs($titres);
        if ($nbNeg > 0) {
            $add('RESTE_NEG', 'AVERTISSEMENT', sprintf('%d reste(s) négatif(s).', $nbNeg));
        }
        $nbHors = 0;
        foreach ($retenus as $r) {
            if (!empty($r['hors_rap_ordo'])) {
                ++$nbHors;
            }
            $nat = trim((string) ($r['nat'] ?? ''));
            if ($nat === '' && empty($r['manuel'])) {
                $add('NAT_VIDE', 'AVERTISSEMENT', 'Nature vide sur un règlement.', $r['ordonnance'] ?? null);
            }
        }
        if ($nbHors > 0) {
            $add(
                'HORS_ORDO',
                'INFO',
                sprintf('%d règlement(s) hors RAP et ordonnances (comptés).', $nbHors),
            );
        }

        if ($totauxSrot !== null) {
            $totEx = '0.00';
            $totAnt = '0.00';
            foreach ($titres as $l) {
                if (($l['code'] ?? '') === 'TOTAL_BUDGET' || ($l['bloc'] ?? '') === 'tresorerie') {
                    $totEx = bcadd($totEx, (string) $l['regl_ex'], 2);
                    $totAnt = bcadd($totAnt, (string) $l['regl_ant'], 2);
                }
            }
            // Recalcul : budget + blocs + trésorerie déjà dans titres
            $srotEx = Montant::normaliser((string) ($totauxSrot['total_regl_ex_srot'] ?? '0'));
            $srotAnt = Montant::normaliser((string) ($totauxSrot['total_regl_ant_srot'] ?? '0'));
            $diffEx = bcsub($totEx, $srotEx, 2);
            $diffAnt = bcsub($totAnt, $srotAnt, 2);
            if (bccomp($diffEx, '0', 2) !== 0 || bccomp($diffAnt, '0', 2) !== 0) {
                $add('DIFF_SROT', 'BLOQUANT', 'Différence avec TOTAL DES REGLEMENTS SROT.', [
                    'diff_ex' => $diffEx,
                    'diff_ant' => $diffAnt,
                ]);
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function finaliserLigne(array $row): array
    {
        $dot = (string) ($row['dotation'] ?? '0.00');
        $ordo = (string) ($row['ordonne'] ?? '0.00');
        $reglEx = (string) ($row['regl_ex'] ?? '0.00');
        $reglAnt = (string) ($row['regl_ant'] ?? '0.00');
        $inst = (string) ($row['instances_ant'] ?? '0.00');
        $restesEx = bcsub($ordo, $reglEx, 2);
        $restesAnt = bcsub($inst, $reglAnt, 2);

        return [
            'code' => $row['code'],
            'libelle' => $row['libelle'],
            'titre' => $row['titre'] ?? '',
            'g_nat' => $row['g_nat'] ?? null,
            'mission' => $row['mission'] ?? '',
            'prog' => $row['prog'] ?? '',
            'bloc' => $row['bloc'] ?? 'budget',
            'dotation' => $dot,
            'ordonne' => $ordo,
            'pct_ord' => self::pct($ordo, $dot),
            'regl_ex' => $reglEx,
            'pct_regl_ex' => self::pct($reglEx, $ordo),
            'restes_ex' => $restesEx,
            'instances_ant' => $inst,
            'regl_ant' => $reglAnt,
            'pct_regl_ant' => self::pct($reglAnt, $inst),
            'restes_ant' => $restesAnt,
            'total_reglements' => bcadd($reglEx, $reglAnt, 2),
            'reste_negatif' => bccomp($restesEx, '0', 2) < 0 || bccomp($restesAnt, '0', 2) < 0,
            '_fw' => $row['_fw'] ?? (($row['bloc'] ?? '') === 'budget' ? 0 : 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function ligneVide(
        string $cle,
        string $titre,
        ?int $gNat,
        string $libelle,
        string $bloc,
    ): array {
        return [
            'code' => $cle,
            'titre' => $titre,
            'g_nat' => $gNat,
            'libelle' => $libelle,
            'bloc' => $bloc,
            'dotation' => '0.00',
            'ordonne' => '0.00',
            'regl_ex' => '0.00',
            'regl_ant' => '0.00',
            'instances_ant' => '0.00',
            'mission' => '',
            'prog' => '',
            '_fw' => $bloc === 'budget' ? 0 : 1,
        ];
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, mixed>
     */
    private static function totaliser(array $lignes, string $code, string $libelle, int $fw): array
    {
        $row = self::ligneVide($code, '', null, $libelle, 'total');
        $row['_fw'] = $fw;
        foreach ($lignes as $l) {
            if (($l['bloc'] ?? '') === 'total') {
                continue;
            }
            foreach (['dotation', 'ordonne', 'regl_ex', 'regl_ant', 'instances_ant'] as $k) {
                $row[$k] = bcadd($row[$k], (string) ($l[$k] ?? '0'), 2);
            }
        }

        return $row;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private static function compterRestesNegatifs(array $lignes): int
    {
        $n = 0;
        foreach ($lignes as $l) {
            if (!empty($l['reste_negatif'])) {
                ++$n;
            }
        }

        return $n;
    }
}
