<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Support;

/**
 * Règles de la création d'un exercice depuis la barre du haut (« Définir l'exercice AAAA ») :
 * toute année absente peut être créée, sans clôturer d'exercice (décision du 2026-12-08).
 * L'ouverture officielle N+1 (clôture de N, recopie de l'exécution N-1) reste le circuit de
 * fin d'année. Pur : testé par CreationExerciceCalculTest.
 */
final class CreationExerciceCalcul
{
    public const ANNEE_MIN = 1990;
    public const ANNEE_MAX = 2100;

    /** Motif du refus, ou null si l'exercice peut être créé. */
    public static function motifRefus(int $annee, bool $existeDeja): ?string
    {
        if ($annee < self::ANNEE_MIN || $annee > self::ANNEE_MAX) {
            return sprintf('Année %d hors plage (%d–%d).', $annee, self::ANNEE_MIN, self::ANNEE_MAX);
        }
        if ($existeDeja) {
            return sprintf('L\'exercice %d existe déjà.', $annee);
        }

        return null;
    }

    /**
     * Exercice dont on reprend les paramètres (loi en vigueur, délai d'arriéré) : le plus proche
     * avant l'année créée, sinon le plus proche après, sinon aucun (valeurs par défaut).
     *
     * @param list<int> $anneesExistantes
     */
    public static function anneeSourceParametres(array $anneesExistantes, int $annee): ?int
    {
        $avant = array_filter($anneesExistantes, static fn (int $a): bool => $a < $annee);
        if ($avant !== []) {
            return max($avant);
        }
        $apres = array_filter($anneesExistantes, static fn (int $a): bool => $a > $annee);

        return $apres !== [] ? min($apres) : null;
    }

    /**
     * Seul mois ouvert à la création : le mois en cours pour l'année en cours, sinon janvier. Les
     * autres s'ouvrent ensuite un par un (décision du 2026-12-21).
     */
    public static function moisInitial(int $annee, \DateTimeImmutable $aujourdhui): int
    {
        return $annee === (int) $aujourdhui->format('Y') ? (int) $aujourdhui->format('n') : 1;
    }

    /** Préfixe des n° d'AD : deux derniers chiffres de l'année (comme l'ouverture officielle). */
    public static function prefixeAd(int $annee): int
    {
        return $annee % 100;
    }
}
