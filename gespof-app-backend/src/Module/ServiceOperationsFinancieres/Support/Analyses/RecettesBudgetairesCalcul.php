<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Analyses;

/**
 * Calculs analyses recettes budgétaires (cumul / mensuel / N-1 / HRE) — lot 13.
 */
final class RecettesBudgetairesCalcul
{
    /**
     * @param list<array<string, mixed>> $lignesDef
     *
     * @return list<array<string, mixed>>
     */
    public static function cumul(AnalyseMontantIndex $idx, array $lignesDef, int $mois, ?string $loiTotale = null): array
    {
        $out = [];
        foreach ($lignesDef as $def) {
            $codes = $def['composition'] ?? [];
            $exec = $codes === [] ? '0' : $idx->cumulCodes($codes, $mois);
            $ant = $mois <= 1 ? '0' : ($codes === [] ? '0' : $idx->cumulCodes($codes, $mois - 1));
            $moisVal = bcsub($exec, $ant, 6);

            $lfi = '0';
            $lfr = '0';
            foreach ($codes as $c) {
                $lfi = bcadd($lfi, $idx->lfi($c), 6);
                $lfr = bcadd($lfr, $idx->lfr($c), 6);
            }
            if ($def['code'] === 'TOTAL' && $loiTotale !== null) {
                $lfi = $loiTotale;
                $lfr = '0';
            }
            $loi = bccomp($lfr, '0', 6) !== 0 ? $lfr : $lfi;
            $taux = bccomp($loi, '0', 6) === 0 ? null : bcmul(bcdiv($exec, $loi, 8), '100', 2);
            $reste = bcsub($loi, $exec, 6);
            if (bccomp($reste, '0', 6) < 0) {
                $reste = '0';
            }

            $out[] = [
                'ordre' => $def['ordre'],
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'type' => $def['type'],
                'lfi' => self::arrondi($lfi),
                'lfr' => self::arrondi($lfr),
                'loi' => self::arrondi($loi),
                'execution' => self::arrondi($exec),
                'execution_ant' => self::arrondi($ant),
                'execution_mois' => self::arrondi($moisVal),
                'taux' => $taux,
                'reste' => self::arrondi($reste),
                'prevision' => '0',
                'taux_prevision' => null,
                '_fw' => in_array($def['type'], ['TOTAL', 'SOUS_TOTAL'], true) ? 1 : 0,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignesDef
     *
     * @return list<array<string, mixed>>
     */
    public static function mensualisee(AnalyseMontantIndex $idx, array $lignesDef): array
    {
        $out = [];
        foreach ($lignesDef as $def) {
            $codes = $def['composition'] ?? [];
            $row = [
                'ordre' => $def['ordre'],
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'type' => $def['type'],
                '_fw' => in_array($def['type'], ['TOTAL', 'SOUS_TOTAL'], true) ? 1 : 0,
            ];
            $cumul = '0';
            for ($m = 1; $m <= 12; ++$m) {
                $v = $codes === [] ? '0' : $idx->moisCodes($codes, $m);
                $row['m'.$m] = self::arrondi($v);
                $cumul = bcadd($cumul, $v, 6);
            }
            $row['cumul'] = self::arrondi($cumul);
            $out[] = $row;
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignesDef
     *
     * @return list<array<string, mixed>>
     */
    public static function comparaisonN1(AnalyseMontantIndex $idx, array $lignesDef, int $mois, ?string $loiTotale = null): array
    {
        $out = [];
        foreach ($lignesDef as $def) {
            $codes = $def['composition'] ?? [];
            $n = $codes === [] ? '0' : $idx->cumulCodes($codes, $mois);
            $n1 = $codes === [] ? '0' : $idx->n1CumulCodes($codes, $mois);
            $ecart = bcsub($n, $n1, 6);
            $lfi = $loiTotale !== null && $def['code'] === 'TOTAL' ? $loiTotale : '0';
            if ($lfi === '0') {
                foreach ($codes as $c) {
                    $lfi = bcadd($lfi, $idx->lfi($c), 6);
                }
            }
            $tauxLfi = bccomp($lfi, '0', 6) === 0 ? null : bcmul(bcdiv($n, $lfi, 8), '100', 2);
            $tauxN1 = bccomp($n1, '0', 6) === 0 ? null : bcmul(bcdiv($n, $n1, 8), '100', 2);
            $evol = bccomp($n1, '0', 6) === 0 ? null : bcmul(bcdiv($ecart, $n1, 8), '100', 2);

            $out[] = [
                'ordre' => $def['ordre'],
                'code' => $def['code'],
                'libelle' => $def['libelle'],
                'type' => $def['type'],
                'lfi' => self::arrondi($lfi),
                'n1' => self::arrondi($n1),
                'n' => self::arrondi($n),
                'ecart' => self::arrondi($ecart),
                'taux_lfi' => $tauxLfi,
                'taux_n_n1' => $tauxN1,
                'evolution' => $evol,
                '_fw' => in_array($def['type'], ['TOTAL', 'SOUS_TOTAL'], true) ? 1 : 0,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignesDef
     *
     * @return list<array<string, mixed>>
     */
    public static function horsExceptionnelles(AnalyseMontantIndex $idx, array $lignesDef, int $mois, ?string $loiTotale = null): array
    {
        $base = self::cumul($idx, $lignesDef, $mois, $loiTotale);
        $out = [];
        foreach ($base as $i => $row) {
            $def = $lignesDef[$i];
            $codes = $def['composition'] ?? [];
            $re = '0';
            for ($m = 1; $m <= $mois; ++$m) {
                foreach ($codes as $c) {
                    $re = bcadd($re, $idx->exceptionnelle($c, $m), 6);
                }
            }
            $brute = (string) $row['execution'];
            $hors = bcsub($brute, $re, 6);
            $loi = (string) $row['loi'];
            $tauxHors = bccomp($loi, '0', 6) === 0 ? null : bcmul(bcdiv($hors, $loi, 8), '100', 2);
            $resteHors = bcsub($loi, $hors, 6);
            if (bccomp($resteHors, '0', 6) < 0) {
                $resteHors = '0';
            }
            $out[] = array_merge($row, [
                'execution_brute' => $brute,
                'recettes_exceptionnelles' => self::arrondi($re),
                'execution_hors_re' => self::arrondi($hors),
                'taux_hors_re' => $tauxHors,
                'reste_hors_re' => self::arrondi($resteHors),
            ]);
        }

        return $out;
    }

    public static function arrondi(string $v): string
    {
        return bcadd($v, '0', 3);
    }
}
