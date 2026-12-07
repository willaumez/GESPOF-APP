<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

/**
 * Matrice RAP Synthèse alignée sur CSV 60 / RAP Global.xlsx (lot 11).
 *
 * Totaux de référence au 30/11/2025 (prévalent sur SPEC §17) :
 * antérieurs 980 432 108 973 · courant 454 344 874 915 · total 1 434 776 983 888.
 */
final class RapSyntheseBuilder
{
    public const REF_ANT = '980432108973';
    public const REF_CRN = '454344874915';
    public const REF_TOTAL = '1434776983888';

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array{
     *   lignes: list<array<string, mixed>>,
     *   matrice: list<array<string, mixed>>,
     *   totaux: array<string, string>,
     *   reference: array<string, string>
     * }
     */
    public static function depuisLignes(array $lignes): array
    {
        /** @var array<string, string> $cells */
        $cells = [];
        $add = static function (string $categ, string $type, string $ex, string $rap) use (&$cells): void {
            $categ = strtoupper(trim($categ));
            $type = strtoupper(trim($type)) === 'INV' ? 'INV' : 'FCT';
            $ex = strtoupper(trim($ex)) === 'CRN' ? 'CRN' : 'ANT';
            if ($categ === '' || $categ === 'NONE') {
                return;
            }
            // CDEL : agrégé à part (pas ENT).
            if ($categ === 'CDEL' || str_starts_with($categ, 'CDEL')) {
                $categ = 'CDEL';
            }
            if (!\in_array($categ, ['ENT', 'AGC', 'TPG', 'CDEL'], true)) {
                return;
            }
            $k = $categ.'|'.$type.'|'.$ex;
            $cells[$k] = bcadd($cells[$k] ?? '0.00', $rap, 2);
        };

        foreach ($lignes as $l) {
            $source = (string) ($l['source'] ?? '');
            $categ = (string) ($l['c_categ'] ?? '');
            if ($source === 'cdel' || $categ === 'CDEL') {
                $categ = 'CDEL';
            }
            $add(
                $categ,
                (string) ($l['type'] ?? 'FCT'),
                (string) ($l['exercice_label'] ?? 'ANT'),
                (string) ($l['rap'] ?? '0.00'),
            );
        }

        $rows = [];
        foreach (['ENT', 'AGC', 'TPG'] as $cat) {
            foreach (['FCT', 'INV'] as $type) {
                foreach (['ANT', 'CRN'] as $ex) {
                    $k = $cat.'|'.$type.'|'.$ex;
                    $rows[] = [
                        'c_categ' => $cat,
                        'type' => $type,
                        'exercice' => $ex,
                        'rap' => $cells[$k] ?? '0.00',
                    ];
                }
            }
        }
        foreach (['ANT', 'CRN'] as $ex) {
            $fct = $cells['CDEL|FCT|'.$ex] ?? '0.00';
            $inv = $cells['CDEL|INV|'.$ex] ?? '0.00';
            $rows[] = [
                'c_categ' => 'CDEL',
                'type' => 'FCT',
                'exercice' => $ex,
                'rap' => $fct,
            ];
            $rows[] = [
                'c_categ' => 'CDEL',
                'type' => 'INV',
                'exercice' => $ex,
                'rap' => $inv,
            ];
        }

        $matrice = [];
        foreach (['ANT', 'CRN'] as $ex) {
            foreach (['ENT' => 'Entreprises', 'AGC' => 'Agences Comptables', 'TPG' => 'Mises à Disposition', 'CDEL' => 'Crédits Délégués'] as $cat => $lib) {
                $fct = $cells[$cat.'|FCT|'.$ex] ?? '0.00';
                $inv = $cells[$cat.'|INV|'.$ex] ?? '0.00';
                $matrice[] = [
                    'bloc' => $ex,
                    'c_categ' => $cat,
                    'libelle' => $lib,
                    'fct' => $fct,
                    'inv' => $inv,
                    'total' => bcadd($fct, $inv, 2),
                ];
            }
            $totFct = '0.00';
            $totInv = '0.00';
            foreach (['ENT', 'AGC', 'TPG', 'CDEL'] as $cat) {
                $totFct = bcadd($totFct, $cells[$cat.'|FCT|'.$ex] ?? '0.00', 2);
                $totInv = bcadd($totInv, $cells[$cat.'|INV|'.$ex] ?? '0.00', 2);
            }
            $matrice[] = [
                'bloc' => $ex,
                'c_categ' => 'TOTAL',
                'libelle' => 'Total Général',
                'fct' => $totFct,
                'inv' => $totInv,
                'total' => bcadd($totFct, $totInv, 2),
            ];
        }

        $ant = '0.00';
        $crn = '0.00';
        foreach ($rows as $r) {
            if ($r['exercice'] === 'ANT') {
                $ant = bcadd($ant, (string) $r['rap'], 2);
            } else {
                $crn = bcadd($crn, (string) $r['rap'], 2);
            }
        }

        return [
            'lignes' => $rows,
            'matrice' => $matrice,
            'totaux' => [
                'antérieurs' => $ant,
                'exercice' => $crn,
                'total' => bcadd($ant, $crn, 2),
            ],
            'reference' => [
                'antérieurs' => self::REF_ANT,
                'exercice' => self::REF_CRN,
                'total' => self::REF_TOTAL,
            ],
        ];
    }
}
