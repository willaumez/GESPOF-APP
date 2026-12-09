<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Différences entre un brouillon et la version dont il part, par contenu (conditions et
 * variante) : la priorité seule ne compte pas comme une modification. Pur.
 */
final class DiffBrouillonCalcul
{
    public const AJOUT = 'ajout';
    public const RETRAIT = 'retrait';
    public const CHANGEMENT = 'changement';
    public const NOTE = 'note';

    /**
     * @return list<array{nature: string, avant: ?RegleDecision, apres: ?RegleDecision}>
     */
    public static function diff(?TableDecision $base, TableDecision $brouillon): array
    {
        /** @var array<string, list<RegleDecision>> $restantes */
        $restantes = [];
        foreach ($base?->regles ?? [] as $r) {
            $restantes[self::signature($base, $r)][] = $r;
        }

        $out = [];
        foreach (SegmentsFlechage::triees($brouillon) as $r) {
            $sig = self::signature($brouillon, $r);
            $avant = isset($restantes[$sig]) ? array_shift($restantes[$sig]) : null;
            if ($avant === null) {
                $out[] = ['nature' => self::AJOUT, 'avant' => null, 'apres' => $r];
                continue;
            }
            if ($base !== null && SegmentsFlechage::sortie($base, $avant) !== SegmentsFlechage::sortie($brouillon, $r)) {
                $out[] = ['nature' => self::CHANGEMENT, 'avant' => $avant, 'apres' => $r];
            } elseif (trim((string) $avant->motif) !== trim((string) $r->motif)) {
                $out[] = ['nature' => self::NOTE, 'avant' => $avant, 'apres' => $r];
            }
        }
        foreach ($restantes as $liste) {
            foreach ($liste as $r) {
                $out[] = ['nature' => self::RETRAIT, 'avant' => $r, 'apres' => null];
            }
        }

        return $out;
    }

    /**
     * État de chaque règle du brouillon (clé de la règle → ajoutee | modifiee).
     *
     * @return array<string, string>
     */
    public static function etats(?TableDecision $base, TableDecision $brouillon): array
    {
        $etats = [];
        foreach (self::diff($base, $brouillon) as $d) {
            if ($d['apres'] === null) {
                continue;
            }
            $etats[(string) $d['apres']->cle] = $d['nature'] === self::AJOUT ? 'ajoutee' : 'modifiee';
        }

        return $etats;
    }

    public static function signature(TableDecision $table, RegleDecision $regle): string
    {
        $conds = SegmentsFlechage::conditions($table, $regle);
        ksort($conds);

        return $regle->variante->value.'|'.json_encode($conds, JSON_UNESCAPED_UNICODE);
    }
}
