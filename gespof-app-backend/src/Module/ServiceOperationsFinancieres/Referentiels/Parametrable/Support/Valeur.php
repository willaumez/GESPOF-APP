<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

/**
 * Normalisation des valeurs avant toute comparaison (moteur paramétrable).
 */
final class Valeur
{
    public static function normaliser(mixed $valeur): string
    {
        if ($valeur === null) {
            return '';
        }
        if (\is_bool($valeur)) {
            return $valeur ? 'vrai' : 'faux';
        }
        if (\is_float($valeur) && floor($valeur) == $valeur) {
            return (string) (int) $valeur;
        }
        if (\is_int($valeur)) {
            return (string) $valeur;
        }

        return trim((string) $valeur);
    }

    public static function numerique(mixed $valeur): ?float
    {
        $n = self::normaliser($valeur);
        if ($n === '' || !is_numeric($n)) {
            return null;
        }

        return (float) $n;
    }
}
