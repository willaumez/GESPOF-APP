<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Ordre automatique des règles (brief §4.3) : une règle nouvelle se place avant la première
 * règle plus générale de son segment ; les exclusions restent en tête, la règle par défaut en
 * dernier. Renumérotation minimale à la publication. Pur.
 */
final class OrdreReglesCalcul
{
    /** Précision d'une condition : la règle la plus précise passe d'abord. */
    public const SCORES = [
        'NAT' => 6,
        'NAT4' => 4,
        'NAT3' => 3,
        'C_IT' => 3,
        'CATEGORIE' => 2,
        'C_NAT' => 2,
        'TITRE' => 1,
    ];

    private const PAS = 10;

    /**
     * @param array<string, string> $cellules
     */
    public static function score(array $cellules): int
    {
        $score = 0;
        foreach (self::SCORES as $col => $points) {
            $c = trim((string) ($cellules[$col] ?? ''));
            if ($c !== '' && $c !== '*') {
                $score += $points;
            }
        }

        return $score;
    }

    /**
     * Place une règle nouvelle.
     *
     * @param array<string, string> $cellules cellules de condition de la règle nouvelle
     *
     * @return array{priorite: ?int, avant: ?RegleDecision, plus_generale: bool}
     *         priorite null : plus de place entre les deux voisines, renuméroter d'abord.
     */
    public static function placer(TableDecision $table, array $cellules): array
    {
        $segments = SegmentsFlechage::segments($table);
        $triees = [];
        foreach ($table->regles as $i => $r) {
            $triees[] = ['regle' => $r, 'segment' => $segments[$i]];
        }
        usort($triees, static fn (array $a, array $b): int => $a['regle']->priorite <=> $b['regle']->priorite);

        $segment = SegmentsFlechage::segmentNouvelle($table->code, $cellules);
        $score = self::score($cellules);
        $titre = trim((string) ($cellules['TITRE'] ?? ''));

        $indexAvant = null;
        $dernierDuSegment = null;
        foreach ($triees as $i => $t) {
            if ($t['segment'] !== $segment) {
                continue;
            }
            $dernierDuSegment = $i;
            $r = $t['regle'];
            if ($indexAvant !== null || $r->variante !== VarianteRegle::TOUTES) {
                continue;
            }
            $titreR = trim((string) ($r->cellules['TITRE'] ?? ''));
            $compatible = $titre === '' || $titreR === '' || $titreR === $titre;
            if ($compatible && self::score(SegmentsFlechage::conditions($table, $r)) < $score) {
                $indexAvant = $i;
            }
        }

        $plusGenerale = $indexAvant !== null;
        if ($indexAvant === null) {
            // En fin de segment ; segment vide : juste avant la règle par défaut.
            if ($dernierDuSegment !== null) {
                $indexAvant = $dernierDuSegment + 1;
            } else {
                $indexAvant = \count($triees);
                foreach ($triees as $i => $t) {
                    if ($t['segment'] === SegmentsFlechage::DEFAUT) {
                        $indexAvant = $i;
                        break;
                    }
                }
            }
        }

        $suivante = $triees[$indexAvant]['regle'] ?? null;
        $precedente = $indexAvant > 0 ? ($triees[$indexAvant - 1]['regle'] ?? null) : null;

        $bas = $precedente?->priorite ?? 0;
        if ($suivante === null) {
            $priorite = $bas + self::PAS;
        } elseif ($suivante->priorite - $bas >= 2) {
            $priorite = intdiv($bas + $suivante->priorite, 2);
        } else {
            $priorite = null;
        }

        return ['priorite' => $priorite, 'avant' => $suivante, 'plus_generale' => $plusGenerale];
    }

    /**
     * Renumérotation minimale : chaque règle prend max(précédente + 10, son multiple de 10
     * supérieur) ; une paire COMPAT / CORRIGEE garde son écart. L'ordre ne change jamais.
     *
     * @param list<RegleDecision> $regles
     *
     * @return array<string, int> clé de la règle → nouvelle priorité (seulement celles qui changent),
     *                            dans l'ordre où les appliquer (de la plus haute à la plus basse)
     */
    public static function renumeroter(array $regles): array
    {
        usort($regles, static fn (RegleDecision $a, RegleDecision $b): int => $a->priorite <=> $b->priorite);

        $nouvelles = [];
        $precedente = null;
        // Priorité nouvelle de la règle qui ouvre la place courante (une paire de variantes
        // partage sa place : COMPAT 340, CORRIGEE 341).
        $place = null;
        $placeAncienne = null;
        foreach ($regles as $r) {
            if ($precedente !== null
                && $r->variante !== VarianteRegle::TOUTES
                && $precedente->variante !== VarianteRegle::TOUTES
                && $r->variante !== $precedente->variante
                && $r->priorite - $placeAncienne < self::PAS) {
                $p = $place + ($r->priorite - $placeAncienne);
            } else {
                $plafond = (int) (ceil($r->priorite / self::PAS) * self::PAS);
                $p = $place === null ? $plafond : max($place + self::PAS, $plafond);
                $place = $p;
                $placeAncienne = $r->priorite;
            }
            $nouvelles[] = [$r, $p];
            $precedente = $r;
        }

        $out = [];
        foreach (array_reverse($nouvelles) as [$r, $p]) {
            if ($p !== $r->priorite) {
                $out[(string) ($r->cle ?? sprintf('%05d', $r->priorite))] = $p;
            }
        }

        return $out;
    }
}
