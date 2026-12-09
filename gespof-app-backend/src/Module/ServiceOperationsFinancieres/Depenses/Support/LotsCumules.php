<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Support;

/**
 * Sélection du lot cumulé « exercice à date » (ECARTS E-03).
 *
 * Les extractions XRGV / CDEL / avances sont réglées du 01/01 à la date
 * de situation : un seul lot actif doit être retenu — celui de la période
 * la plus récente ≤ période choisie — sinon janvier est compté N fois.
 */
final class LotsCumules
{
    /**
     * Index de la période retenue (mois max parmi celles qui ont au moins un lot).
     *
     * @param list<int> $moisParPeriode     mois de chaque période candidate (déjà ≤ mois cible)
     * @param list<int> $nbLotsParPeriode   nombre de lots actifs correspondants
     */
    public static function indexPeriodeRetenue(array $moisParPeriode, array $nbLotsParPeriode): ?int
    {
        $bestIdx = null;
        $bestMois = PHP_INT_MIN;
        foreach ($moisParPeriode as $i => $mois) {
            $nb = $nbLotsParPeriode[$i] ?? 0;
            if ($nb > 0 && $mois >= $bestMois) {
                $bestMois = $mois;
                $bestIdx = $i;
            }
        }

        return $bestIdx;
    }

    /**
     * Filtre les mois de périodes à ceux ≤ mois cible.
     *
     * @param list<int> $mois
     *
     * @return list<int>
     */
    public static function moisJusqua(array $mois, int $moisMax): array
    {
        return array_values(array_filter(
            $mois,
            static fn (int $m): bool => $m <= $moisMax,
        ));
    }
}
