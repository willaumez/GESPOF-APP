<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Support;

/**
 * Clé normalisée de plage pour sof_sync_activite.
 * - Plage mois calendaire (1er → fin du même mois) → `Y-m`
 * - Sinon → `debut_fin` ISO
 */
final class PlageCle
{
    public static function depuisDates(\DateTimeImmutable $debut, \DateTimeImmutable $fin): string
    {
        $debutJour = $debut->setTime(0, 0);
        $finJour = $fin->setTime(0, 0);
        $premier = $finJour->modify('first day of this month')->setTime(0, 0);
        $dernier = $finJour->modify('last day of this month')->setTime(0, 0);

        if ($debutJour->format('Y-m-d') === $premier->format('Y-m-d')
            && $debutJour->format('Y-m') === $finJour->format('Y-m')
            && ($finJour->format('Y-m-d') === $dernier->format('Y-m-d')
                || $finJour <= $dernier)
        ) {
            // Mois SROT / topbar mois : clé compacte même si fin = date_situation &lt; fin de mois.
            if ($debutJour->format('Y-m') === $finJour->format('Y-m')
                && (int) $debutJour->format('d') === 1
            ) {
                return $finJour->format('Y-m');
            }
        }

        return $debutJour->format('Y-m-d').'_'.$finJour->format('Y-m-d');
    }

    public static function depuisPlage(PlageDates $plage): string
    {
        return self::depuisDates($plage->debut, $plage->fin);
    }

    public static function depuisMoisPeriode(int $annee, int $mois): string
    {
        return sprintf('%04d-%02d', $annee, $mois);
    }
}
