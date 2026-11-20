<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Analyses;

/**
 * Recettes affectées = taux (CSV 41) × montant du code (mois / cumul).
 */
final class RecettesAffecteesCalcul
{
    /**
     * @return list<array{code_recette: string, taux: string, beneficiaire: string, nature: string}>
     */
    public static function chargerTaux(string $chemin): array
    {
        if (!is_file($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $code = trim((string) ($row[1] ?? ''));
            $taux = trim((string) ($row[2] ?? ''));
            $benef = strtoupper(trim((string) ($row[3] ?? '')));
            $role = strtoupper(trim((string) ($row[5] ?? '')));
            if ($code === '' || $taux === '' || $role === 'SOUS_TOTAL') {
                continue;
            }
            if (!preg_match('/^-?\d+(\.\d+)?$/', str_replace(',', '.', $taux))) {
                continue;
            }
            $out[] = [
                'code_recette' => $code,
                'taux' => str_replace(',', '.', $taux),
                'beneficiaire' => $benef,
                'nature' => trim((string) ($row[4] ?? '')),
            ];
        }
        fclose($fh);

        return $out;
    }

    /**
     * @param list<array{code_recette: string, taux: string, beneficiaire: string, nature: string}> $taux
     *
     * @return array{total: string, pt: string, cnamgs: string, pensions: string, collectivites: string, par_mois: array<int, string>}
     */
    public static function agregats(AnalyseMontantIndex $idx, array $taux, int $mois): array
    {
        $total = '0';
        $pt = '0';
        $cnamgs = '0';
        $pens = '0';
        $col = '0';
        $parMois = array_fill(1, 12, '0');

        for ($m = 1; $m <= 12; ++$m) {
            $moisSum = '0';
            foreach ($taux as $t) {
                $mt = bcmul($idx->mois($t['code_recette'], $m), $t['taux'], 8);
                $moisSum = bcadd($moisSum, $mt, 6);
                if ($m <= $mois) {
                    $total = bcadd($total, $mt, 6);
                    $b = $t['beneficiaire'];
                    if (str_contains($b, 'CNAMGS') || str_contains($b, 'ASSURANCE MALADIE')) {
                        $cnamgs = bcadd($cnamgs, $mt, 6);
                    } elseif (str_contains($b, 'PENSION') || $t['code_recette'] === '410') {
                        $pens = bcadd($pens, $mt, 6);
                    } elseif (str_contains($b, 'COLLECTIVIT')) {
                        $col = bcadd($col, $mt, 6);
                    } elseif (
                        str_contains($b, 'CAS')
                        || str_contains($b, 'SPORT')
                        || str_contains($b, 'ROUTIER')
                        || str_contains($b, 'VPE')
                        || in_array($t['code_recette'], ['310', '311', '312', '313', '314', '314A', '315', '315A', '316', '319'], true)
                    ) {
                        $pt = bcadd($pt, $mt, 6);
                    } else {
                        $pt = bcadd($pt, $mt, 6);
                    }
                }
            }
            $parMois[$m] = $moisSum;
        }

        // PT = total − CNAMGS − pensions − collectivités (si non classé ailleurs)
        // Acceptance : PT 37086 — souvent hors cotisations/pensions.
        if (bccomp($pt, '0', 3) === 0) {
            $pt = bcsub(bcsub(bcsub($total, $cnamgs, 6), $pens, 6), $col, 6);
        }

        return [
            'total' => $total,
            'pt' => $pt,
            'cnamgs' => $cnamgs,
            'pensions' => $pens,
            'collectivites' => $col,
            'par_mois' => $parMois,
        ];
    }
}
