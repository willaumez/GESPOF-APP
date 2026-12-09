<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Blocs d'une table de fléchage, lus d'après le contenu des règles (pas d'après des plages de
 * priorités, pour rester justes après une renumérotation). Pur.
 *
 * - exclusion : règles de tête qui écartent des opérations (sortie vide ou NONE) ;
 * - anterieur / exercice : Règlements (TYPE = ANT ou non), Avances (AVANCE_EXERCICE) ;
 * - principal : les autres tables ;
 * - defaut : règle sans condition, toujours en dernier.
 */
final class SegmentsFlechage
{
    public const EXCLUSION = 'exclusion';
    public const ANTERIEUR = 'anterieur';
    public const EXERCICE = 'exercice';
    public const PRINCIPAL = 'principal';
    public const DEFAUT = 'defaut';

    /**
     * Segment de chaque règle, dans l'ordre de $table->regles.
     *
     * @return list<string>
     */
    public static function segments(TableDecision $table): array
    {
        $premierMarque = null;
        $premierCompte = null;
        foreach (self::triees($table) as $r) {
            if (self::marque($table->code, $r->cellules) !== null) {
                $premierMarque ??= $r->priorite;
            }
            if (self::conditions($table, $r) !== [] && !self::sortieExclue(self::sortie($table, $r))) {
                $premierCompte ??= $r->priorite;
            }
        }

        $out = [];
        foreach ($table->regles as $r) {
            $out[] = self::segmentDe($table, $r, $premierMarque, $premierCompte);
        }

        return $out;
    }

    /** Segment d'une règle à ajouter (cellules de condition seulement). */
    public static function segmentNouvelle(string $table, array $cellules): string
    {
        $marque = self::marque($table, $cellules);
        if ($marque !== null) {
            return $marque;
        }
        if ($table === 'REGLEMENTS') {
            return self::EXERCICE;
        }

        return self::PRINCIPAL;
    }

    /**
     * Cellules de condition renseignées (colonnes ENTREE et DERIVEE).
     *
     * @return array<string, string>
     */
    public static function conditions(TableDecision $table, RegleDecision $regle): array
    {
        $out = [];
        foreach ($table->colonnes as $col) {
            if ($col->role !== RoleColonneReferentiel::ENTREE && $col->role !== RoleColonneReferentiel::DERIVEE) {
                continue;
            }
            $c = trim((string) ($regle->cellules[$col->code] ?? ''));
            if ($c !== '' && $c !== '*') {
                $out[$col->code] = $c;
            }
        }

        return $out;
    }

    /** Colonne de sortie principale (CODE, TITRE, TITRE_BUD, EXERCICE…). */
    public static function colonneSortie(TableDecision $table): string
    {
        foreach ($table->colonnes as $col) {
            if ($col->role === RoleColonneReferentiel::SORTIE) {
                return $col->code;
            }
        }

        return 'CODE';
    }

    public static function sortie(TableDecision $table, RegleDecision $regle): string
    {
        return trim((string) ($regle->cellules[self::colonneSortie($table)] ?? ''));
    }

    /** Sortie « jamais compté » (vide) ou « à traiter » (NONE). */
    public static function sortieExclue(string $sortie): bool
    {
        $s = trim($sortie);

        return $s === '' || $s === '(vide)' || strtoupper($s) === 'NONE';
    }

    /**
     * @return list<RegleDecision>
     */
    public static function triees(TableDecision $table): array
    {
        $regles = $table->regles;
        usort($regles, static fn (RegleDecision $a, RegleDecision $b): int => $a->priorite <=> $b->priorite);

        return $regles;
    }

    private static function segmentDe(TableDecision $table, RegleDecision $r, ?int $premierMarque, ?int $premierCompte): string
    {
        if (self::conditions($table, $r) === []) {
            return self::DEFAUT;
        }
        $marque = self::marque($table->code, $r->cellules);
        if ($marque !== null) {
            return $marque;
        }

        return match ($table->code) {
            'REGLEMENTS' => $premierMarque !== null && $r->priorite < $premierMarque ? self::EXCLUSION : self::EXERCICE,
            'ABCD' => $premierMarque === null || $r->priorite < $premierMarque ? self::EXCLUSION : self::PRINCIPAL,
            default => self::sortieExclue(self::sortie($table, $r)) && ($premierCompte === null || $r->priorite < $premierCompte)
                ? self::EXCLUSION
                : self::PRINCIPAL,
        };
    }

    /**
     * @param array<string, string> $cellules
     */
    private static function marque(string $table, array $cellules): ?string
    {
        if ($table === 'REGLEMENTS') {
            return strtoupper(trim((string) ($cellules['TYPE'] ?? ''))) === 'ANT' ? self::ANTERIEUR : null;
        }
        if ($table === 'ABCD') {
            return match (mb_strtolower(trim((string) ($cellules['AVANCE_EXERCICE'] ?? '')))) {
                'vrai' => self::EXERCICE,
                'faux' => self::ANTERIEUR,
                default => null,
            };
        }

        return null;
    }
}
