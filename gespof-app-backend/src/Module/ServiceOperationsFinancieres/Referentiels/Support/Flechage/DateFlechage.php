<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

/**
 * Date à laquelle une opération est fléchée : la version des règles appliquée est celle en
 * vigueur à cette date. Date de l'opération (règlement, comptabilisation), à défaut le
 * dernier jour du mois de l'opération, à défaut celui de la période traitée.
 * Pur : testé par DateFlechageTest.
 */
final class DateFlechage
{
    /** Clés de date d'opération, par ordre de préférence. */
    private const CLES_DATE = ['dat_regl', 'd_regl', 'DAT_REGL', 'D_REGL', 'd_cpta', 'D_CPTA'];

    /**
     * @param array<string, mixed> $ligne
     */
    public static function pourLigne(array $ligne, int $annee, int $moisPeriode): \DateTimeImmutable
    {
        foreach (self::CLES_DATE as $cle) {
            $date = self::depuisValeur($ligne[$cle] ?? null);
            if ($date instanceof \DateTimeImmutable) {
                return $date;
            }
        }

        $mois = isset($ligne['mois']) && is_numeric($ligne['mois']) ? (int) $ligne['mois'] : 0;

        return self::finDeMois($annee, $mois >= 1 && $mois <= 12 ? $mois : $moisPeriode);
    }

    public static function finDeMois(int $annee, int $mois): \DateTimeImmutable
    {
        return (new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, max(1, min(12, $mois)))))
            ->modify('last day of this month');
    }

    /** Date lue dans une cellule (objet date, AAAA-MM-JJ ou JJ/MM/AAAA), ou null. */
    public static function depuisValeur(mixed $valeur): ?\DateTimeImmutable
    {
        if ($valeur instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($valeur)->setTime(0, 0);
        }
        if (!is_string($valeur) || trim($valeur) === '') {
            return null;
        }
        $brut = trim($valeur);
        foreach (['!Y-m-d', '!Y-m-d H:i:s', '!d/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $brut);
            if ($date instanceof \DateTimeImmutable) {
                return $date;
            }
        }

        return null;
    }
}
