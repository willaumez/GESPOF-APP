<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Exécution d'une chaîne de tables de décision.
 */
final class ChaineFlechageMoteur
{
    /**
     * @param list<EtapeChaine>               $etapes
     * @param array<string, TableDecision>    $tables
     * @param array<string, mixed>            $entrees
     * @param array<string, mixed>            $parametres
     *
     * @return array{contexte: array<string, mixed>, trace: list<array<string, mixed>>}
     */
    public static function executer(
        array $etapes,
        array $tables,
        array $entrees,
        VarianteRegle $variante = VarianteRegle::COMPAT,
        array $parametres = [],
    ): array {
        $contexte = $entrees;
        $trace = [];
        usort($etapes, static fn (EtapeChaine $a, EtapeChaine $b): int => $a->etape <=> $b->etape);

        foreach ($etapes as $etape) {
            if ($etape->condition !== null && $etape->condition !== ''
                && !self::conditionEtape($etape->condition, $contexte)) {
                $trace[] = [
                    'etape' => $etape->etape,
                    'table' => $etape->table,
                    'ignoree' => true,
                    'condition' => $etape->condition,
                ];
                continue;
            }

            $table = $tables[$etape->table] ?? null;
            if ($table === null) {
                throw new DonneesInvalidesException(sprintf('Table « %s » absente de la chaîne.', $etape->table));
            }

            $entreesEtape = self::mapper($etape->mappingEntrees, $contexte);
            $res = $table->appliquer($entreesEtape, $variante, $parametres);
            $valeurSortie = $res->sorties[$etape->sortie] ?? ($res->sorties[array_key_first($res->sorties) ?: ''] ?? '');
            // La sortie de l'étape est écrite sous le nom de colonne de sortie de la table
            // (et aussi sous le libellé « sortie » si distinct — on écrit le code colonne déclaré).
            foreach ($res->sorties as $code => $val) {
                $contexte[$code] = $val;
            }
            // Si le champ sortie de la chaîne pointe vers une clé du contexte d'entrée mappée,
            // on s'assure que le nom attendu par l'étape suivante est présent.
            if ($etape->sortie !== '' && !\array_key_exists($etape->sortie, $contexte)) {
                $contexte[$etape->sortie] = $valeurSortie;
            }

            $trace[] = [
                'etape' => $etape->etape,
                'table' => $etape->table,
                'priorite' => $res->priorite,
                'sorties' => $res->sorties,
                'motif' => $res->motif,
            ];
        }

        return ['contexte' => $contexte, 'trace' => $trace];
    }

    /**
     * @param array<string, string> $mapping
     * @param array<string, mixed>  $contexte
     *
     * @return array<string, mixed>
     */
    public static function mapper(array $mapping, array $contexte): array
    {
        $out = [];
        foreach ($mapping as $cible => $source) {
            $out[$cible] = self::resoudreSource(trim($source), $contexte);
        }

        return $out;
    }

    /**
     * Parse « CIBLE=SOURCE, CIBLE2=SOURCE2 » ou « NOM » (même nom).
     *
     * @return array<string, string>
     */
    public static function parserMapping(string $brut): array
    {
        $brut = trim($brut);
        if ($brut === '') {
            return [];
        }
        $map = [];
        foreach (explode(',', $brut) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (str_contains($part, '=')) {
                [$c, $s] = array_map('trim', explode('=', $part, 2));
                $map[$c] = $s;
            } else {
                $map[$part] = $part;
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $contexte
     */
    public static function conditionEtape(string $condition, array $contexte): bool
    {
        $c = trim($condition);
        if ($c === '') {
            return true;
        }
        if (preg_match('/^(\w+)\s*(<=|>=|!=|=|<|>)\s*(-?\d+(?:\.\d+)?)$/', $c, $m) !== 1) {
            throw new DonneesInvalidesException(sprintf('Condition d\'étape invalide : %s', $condition));
        }
        $champ = $m[1];
        $op = $m[2];
        $seuil = (float) $m[3];
        $x = Valeur::numerique($contexte[$champ] ?? null) ?? 0.0;

        return match ($op) {
            '<' => $x < $seuil,
            '<=' => $x <= $seuil,
            '>' => $x > $seuil,
            '>=' => $x >= $seuil,
            '=', '==' => $x == $seuil,
            '!=' => $x != $seuil,
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $contexte
     */
    private static function resoudreSource(string $source, array $contexte): mixed
    {
        if ($source === '') {
            return '';
        }
        if (preg_match("/^'(.*)'$/s", $source, $m) === 1) {
            return $m[1];
        }
        $low = mb_strtolower($source);
        if ($low === 'vrai' || $low === 'faux') {
            return $low === 'vrai';
        }
        if (preg_match('/^-?\d+(\.\d+)?$/', $source) === 1) {
            return str_contains($source, '.') ? (float) $source : (int) $source;
        }

        return $contexte[$source] ?? '';
    }
}
