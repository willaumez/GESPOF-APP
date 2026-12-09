<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;

/**
 * Compare buckets Oracle GROUP BY vs agrégation PHP du détail Forms
 * (mêmes filtres métier : REG, titre 2, G_NAT, EX/ANT).
 */
final class ExecutionAgreagatsComparateur
{
    /**
     * Agrège le détail XRGV comme le SQL agrégé titre × G_NAT (titres 1–6).
     *
     * @param list<array<string, mixed>> $reglementsNormalises
     *
     * @return array<string, array{titre: string, g_nat: int, regl_ex: string, regl_ant: string, nb_lignes: int}>
     */
    public static function bucketsXrgvTitreGnatDepuisDetail(
        array $reglementsNormalises,
        int $annee,
        string $titre2Mode = 'classeur',
        bool $dedup = true,
    ): array {
        $params = ExecutionDepensesParametres::defaut();
        $params->titre2Courant = $titre2Mode === 'script' ? 'script' : 'classeur';
        $retenus = $dedup
            ? ExecutionDepensesCalcul::retenusReglements($reglementsNormalises, $annee, $params)
            : ExecutionDepensesCalcul::retenusReglementsSansDedup($reglementsNormalises, $annee, $params);

        $out = [];
        foreach ($retenus as $r) {
            $titre = ExecutionDotations::normaliserTitre((string) ($r['titre'] ?? ''));
            $t = (int) $titre;
            if ($t < 1 || $t > 6) {
                continue;
            }
            $gNat = (int) ($r['g_nat'] ?? ExecutionDepensesCalcul::gNat((string) ($r['nat'] ?? '')));
            $cle = $titre.'|'.$gNat;
            if (!isset($out[$cle])) {
                $out[$cle] = [
                    'titre' => $titre,
                    'g_nat' => $gNat,
                    'regl_ex' => '0.00',
                    'regl_ant' => '0.00',
                    'nb_lignes' => 0,
                ];
            }
            $mt = Montant::normaliser((string) ($r['m_regl'] ?? '0'));
            $out[$cle]['nb_lignes']++;
            if (!empty($r['est_ant'])) {
                $out[$cle]['regl_ant'] = bcadd($out[$cle]['regl_ant'], $mt, 2);
            } else {
                $out[$cle]['regl_ex'] = bcadd($out[$cle]['regl_ex'], $mt, 2);
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Agrège le détail XRGV comme le SQL agrégé mission × prog.
     *
     * @param list<array<string, mixed>> $reglementsNormalises
     *
     * @return array<string, array{mission: string, prog: string, regl_ex: string, regl_ant: string, nb_lignes: int}>
     */
    public static function bucketsXrgvMissionProgDepuisDetail(
        array $reglementsNormalises,
        int $annee,
        string $titre2Mode = 'classeur',
        bool $dedup = true,
    ): array {
        $params = ExecutionDepensesParametres::defaut();
        $params->titre2Courant = $titre2Mode === 'script' ? 'script' : 'classeur';
        $retenus = $dedup
            ? ExecutionDepensesCalcul::retenusReglements($reglementsNormalises, $annee, $params)
            : ExecutionDepensesCalcul::retenusReglementsSansDedup($reglementsNormalises, $annee, $params);

        $out = [];
        foreach ($retenus as $r) {
            $mis = trim((string) ($r['mission'] ?? '')) !== ''
                ? trim((string) $r['mission'])
                : '?';
            $prog = trim((string) ($r['prog'] ?? '')) !== ''
                ? trim((string) $r['prog'])
                : '?';
            $cle = $mis.'|'.$prog;
            if (!isset($out[$cle])) {
                $out[$cle] = [
                    'mission' => $mis,
                    'prog' => $prog,
                    'regl_ex' => '0.00',
                    'regl_ant' => '0.00',
                    'nb_lignes' => 0,
                ];
            }
            $mt = Montant::normaliser((string) ($r['m_regl'] ?? '0'));
            $out[$cle]['nb_lignes']++;
            if (!empty($r['est_ant'])) {
                $out[$cle]['regl_ant'] = bcadd($out[$cle]['regl_ant'], $mt, 2);
            } else {
                $out[$cle]['regl_ex'] = bcadd($out[$cle]['regl_ex'], $mt, 2);
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Agrège le détail XLOP comme le SQL agrégé titre × G_NAT (titres 1–6).
     *
     * @param list<array<string, mixed>> $ordonnancesNormalisees
     *
     * @return array<string, array{titre: string, g_nat: int, ordonne: string, nb_lignes: int}>
     */
    public static function bucketsXlopTitreGnatDepuisDetail(array $ordonnancesNormalisees): array
    {
        $out = [];
        foreach ($ordonnancesNormalisees as $o) {
            $titre = ExecutionDotations::normaliserTitre((string) ($o['tit'] ?? $o['titre'] ?? ''));
            $t = (int) $titre;
            if ($t < 1 || $t > 6) {
                continue;
            }
            $gNat = ExecutionDepensesCalcul::gNat((string) ($o['nat'] ?? ''));
            $cle = $titre.'|'.$gNat;
            if (!isset($out[$cle])) {
                $out[$cle] = [
                    'titre' => $titre,
                    'g_nat' => $gNat,
                    'ordonne' => '0.00',
                    'nb_lignes' => 0,
                ];
            }
            $mt = Montant::normaliser((string) ($o['m_brut'] ?? '0'));
            $out[$cle]['ordonne'] = bcadd($out[$cle]['ordonne'], $mt, 2);
            $out[$cle]['nb_lignes']++;
        }
        ksort($out);

        return $out;
    }

    /**
     * Agrège le détail XLOP comme le SQL agrégé mission × prog.
     *
     * @param list<array<string, mixed>> $ordonnancesNormalisees
     *
     * @return array<string, array{mission: string, prog: string, ordonne: string, nb_lignes: int}>
     */
    public static function bucketsXlopMissionProgDepuisDetail(array $ordonnancesNormalisees): array
    {
        $out = [];
        foreach ($ordonnancesNormalisees as $o) {
            $mis = trim((string) ($o['mis'] ?? $o['mission'] ?? '')) !== ''
                ? trim((string) ($o['mis'] ?? $o['mission'] ?? ''))
                : '?';
            $prog = trim((string) ($o['prog'] ?? '')) !== ''
                ? trim((string) $o['prog'])
                : '?';
            $cle = $mis.'|'.$prog;
            if (!isset($out[$cle])) {
                $out[$cle] = [
                    'mission' => $mis,
                    'prog' => $prog,
                    'ordonne' => '0.00',
                    'nb_lignes' => 0,
                ];
            }
            $mt = Montant::normaliser((string) ($o['m_brut'] ?? '0'));
            $out[$cle]['ordonne'] = bcadd($out[$cle]['ordonne'], $mt, 2);
            $out[$cle]['nb_lignes']++;
        }
        ksort($out);

        return $out;
    }

    /**
     * Indexe les buckets Oracle (clés majuscules possibles).
     *
     * @param list<array<string, mixed>> $lignes
     * @param list<string>               $clesDimension  ex. ['titre','g_nat']
     * @param list<string>               $colsMontant    ex. ['regl_ex','regl_ant']
     *
     * @return array<string, array<string, mixed>>
     */
    public static function indexerBucketsOracle(
        array $lignes,
        array $clesDimension,
        array $colsMontant,
    ): array {
        $out = [];
        foreach ($lignes as $lig) {
            $parts = [];
            $row = [];
            foreach ($clesDimension as $col) {
                $v = self::cellule($lig, $col);
                if ($col === 'g_nat') {
                    $v = (string) (int) $v;
                } elseif ($col === 'titre') {
                    $v = ExecutionDotations::normaliserTitre((string) $v);
                } else {
                    $v = trim((string) $v);
                    if ($v === '') {
                        $v = '?';
                    }
                }
                $parts[] = $v;
                $row[$col] = $col === 'g_nat' ? (int) $v : $v;
            }
            $cle = implode('|', $parts);
            if (!isset($out[$cle])) {
                $out[$cle] = $row;
                foreach ($colsMontant as $m) {
                    $out[$cle][$m] = '0.00';
                }
                $out[$cle]['nb_lignes'] = 0;
            }
            foreach ($colsMontant as $m) {
                $out[$cle][$m] = bcadd(
                    $out[$cle][$m],
                    Montant::normaliser((string) self::cellule($lig, $m)),
                    2,
                );
            }
            $nb = self::cellule($lig, 'nb_lignes');
            $out[$cle]['nb_lignes'] += $nb !== null && $nb !== '' ? (int) $nb : 1;
        }
        ksort($out);

        return $out;
    }

    /**
     * @param array<string, array<string, mixed>> $attendu  référence (détail PHP)
     * @param array<string, array<string, mixed>> $obtenu   Oracle agrégé
     * @param list<string>                        $colsMontant
     *
     * @return list<array{cle: string, col: string, attendu: string, obtenu: string, ecart: string}>
     */
    public static function diffMontants(
        array $attendu,
        array $obtenu,
        array $colsMontant,
        string $tolerance = '0.00',
    ): array {
        $ecarts = [];
        $cles = array_unique([...array_keys($attendu), ...array_keys($obtenu)]);
        sort($cles);
        foreach ($cles as $cle) {
            $a = $attendu[$cle] ?? null;
            $o = $obtenu[$cle] ?? null;
            foreach ($colsMontant as $col) {
                $va = Montant::normaliser((string) ($a[$col] ?? '0'));
                $vo = Montant::normaliser((string) ($o[$col] ?? '0'));
                $ecart = bcsub($vo, $va, 2);
                if (bccomp(self::absBc($ecart), $tolerance, 2) > 0) {
                    $ecarts[] = [
                        'cle' => $cle,
                        'col' => $col,
                        'attendu' => $va,
                        'obtenu' => $vo,
                        'ecart' => $ecart,
                    ];
                }
            }
        }

        return $ecarts;
    }

    /**
     * Totaux globaux sur une colonne.
     *
     * @param array<string, array<string, mixed>> $buckets
     */
    public static function totalColonne(array $buckets, string $col): string
    {
        $t = '0.00';
        foreach ($buckets as $b) {
            $t = bcadd($t, Montant::normaliser((string) ($b[$col] ?? '0')), 2);
        }

        return $t;
    }

    private static function absBc(string $n): string
    {
        return bccomp($n, '0', 2) < 0 ? bcmul($n, '-1', 2) : $n;
    }

    /**
     * @param array<string, mixed> $lig
     */
    private static function cellule(array $lig, string $col): mixed
    {
        if (array_key_exists($col, $lig)) {
            return $lig[$col];
        }
        $up = strtoupper($col);

        return $lig[$up] ?? null;
    }
}
