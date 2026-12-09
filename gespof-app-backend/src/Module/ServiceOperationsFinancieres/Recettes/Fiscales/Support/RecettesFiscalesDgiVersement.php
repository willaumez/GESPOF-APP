<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;

/**
 * Agrégation DGI → ligne_flechee (ECARTS E-04).
 * Une ligne par code × mois = somme des modes de recouvrement.
 */
final class RecettesFiscalesDgiVersement
{
    public const SOURCE = 'dgi';

    /**
     * @param list<array{rubrique_code: string, mois: int, montant: string}> $lignesModes
     *
     * @return list<array{rubrique_code: string, mois: int, montant: string}>
     */
    public static function agregatsParCodeMois(array $lignesModes): array
    {
        /** @var array<string, string> $agg clé code|mois */
        $agg = [];
        foreach ($lignesModes as $row) {
            $code = trim($row['rubrique_code']);
            $mois = $row['mois'];
            if ($code === '' || $mois < 1 || $mois > 12) {
                continue;
            }
            $cle = $code.'|'.$mois;
            $agg[$cle] = bcadd($agg[$cle] ?? '0.00', Montant::normaliser($row['montant']), 2);
        }

        $out = [];
        foreach ($agg as $cle => $montant) {
            if (bccomp($montant, '0.00', 2) === 0) {
                continue;
            }
            [$code, $mois] = explode('|', $cle, 2);
            $out[] = [
                'rubrique_code' => $code,
                'mois' => (int) $mois,
                'montant' => $montant,
            ];
        }

        usort(
            $out,
            static fn (array $a, array $b): int => [$a['rubrique_code'], $a['mois']]
                <=> [$b['rubrique_code'], $b['mois']],
        );

        return $out;
    }
}
