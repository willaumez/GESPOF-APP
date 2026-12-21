<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Support;

use Symfony\Component\Lock\LockInterface;

/**
 * Deux demandes d'extraction en même temps (page ouverte et préchargement, ou deux utilisateurs) :
 * la seconde attend la première et reprend son résultat, au lieu d'échouer ou de relire Oracle.
 */
final class ExtractionConcurrente
{
    /** Une extraction date son résultat avant de l'écrire : marge entre les deux. */
    private const MARGE_SECONDES = 900;

    /** Prend le verrou. Renvoie true s'il a fallu attendre une extraction en cours. */
    public static function prendre(LockInterface $verrou): bool
    {
        if ($verrou->acquire()) {
            return false;
        }
        $verrou->acquire(true);

        return true;
    }

    /** L'extraction attendue était bien celle de cette période (et non celle d'un autre mois). */
    public static function vientDEtreFaite(?\DateTimeImmutable $extraitLe, \DateTimeImmutable $demande): bool
    {
        return $extraitLe !== null && $extraitLe->getTimestamp() >= $demande->getTimestamp() - self::MARGE_SECONDES;
    }
}
