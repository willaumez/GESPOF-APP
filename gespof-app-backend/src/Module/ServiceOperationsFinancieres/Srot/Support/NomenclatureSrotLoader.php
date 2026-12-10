<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Support;

/**
 * Charge la nomenclature SROT (composition signée) depuis les CSV listes.
 *
 * Source de vérité des totaux : composition, jamais l'arbre parent/enfant.
 * Le champ `niveau` sert uniquement à l'affichage (retrait sections / sous-sections).
 *
 * @phpstan-type LigneNomenclature array{
 *   ligne_rd: int,
 *   code: string,
 *   libelle: string,
 *   type: string,
 *   composition: string,
 *   code_tofe: string,
 *   parent_ligne_rd: int|null,
 *   niveau: int
 * }
 */
final class NomenclatureSrotLoader
{
    /** @var array{RECETTE?: list<LigneNomenclature>, DEPENSE?: list<LigneNomenclature>}|null */
    private static ?array $cache = null;

    /**
     * @return list<LigneNomenclature>
     */
    public static function charger(string $sens): array
    {
        $cle = strtoupper(trim($sens)) === 'DEPENSE' ? 'DEPENSE' : 'RECETTE';
        $all = self::tout();

        return $all[$cle];
    }

    /**
     * @return array{RECETTE: list<LigneNomenclature>, DEPENSE: list<LigneNomenclature>}
     */
    public static function tout(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $base = dirname(__DIR__, 5).'/resources/sof/parametrable/listes';
        self::$cache = [
            'RECETTE' => self::enrichirNiveaux(self::lire($base.'/10-nomenclature-srot-recettes.csv')),
            'DEPENSE' => self::enrichirNiveaux(self::lire($base.'/11-nomenclature-srot-depenses.csv')),
        ];

        return self::$cache;
    }

    /**
     * Index code SROT → ligne_rd (feuilles avec code uniquement).
     *
     * @return array<string, int>
     */
    public static function indexCodeVersLigneRd(string $sens): array
    {
        $out = [];
        foreach (self::charger($sens) as $l) {
            if ($l['code'] !== '' && $l['ligne_rd'] > 0) {
                $out[$l['code']] = $l['ligne_rd'];
            }
        }

        return $out;
    }

    /**
     * @return list<LigneNomenclature>
     */
    private static function lire(string $chemin): array
    {
        if (!is_readable($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        $header = fgetcsv($fh, 0, ';', '"', '\\');
        if ($header === false) {
            fclose($fh);

            return [];
        }
        $map = [];
        foreach ($header as $i => $col) {
            $map[strtolower(trim((string) $col))] = $i;
        }
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $ligneRd = (int) ($row[$map['ligne_rd'] ?? 0] ?? 0);
            $type = mb_strtoupper(trim((string) ($row[$map['type'] ?? 3] ?? '')));
            if ($ligneRd < 1 || $type === 'NOTE') {
                continue;
            }
            $parentBrut = trim((string) ($row[$map['parent_ligne_rd'] ?? 4] ?? ''));
            $parentLigne = self::premierParentLigne($parentBrut);
            $out[] = [
                'ligne_rd' => $ligneRd,
                'code' => trim((string) ($row[$map['code'] ?? 1] ?? '')),
                'libelle' => trim((string) ($row[$map['libelle'] ?? 2] ?? '')),
                'type' => $type,
                'composition' => trim((string) ($row[$map['composition'] ?? 5] ?? '')),
                'code_tofe' => trim((string) ($row[$map['code_tofe_corrige'] ?? $map['code_tofe'] ?? 9] ?? '')),
                'parent_ligne_rd' => $parentLigne,
                'niveau' => 0,
            ];
        }
        fclose($fh);

        return $out;
    }

    /**
     * @param list<LigneNomenclature> $lignes
     *
     * @return list<LigneNomenclature>
     */
    private static function enrichirNiveaux(array $lignes): array
    {
        if ($lignes === []) {
            return $lignes;
        }

        /** @var array<int, LigneNomenclature> $parRd */
        $parRd = [];
        foreach ($lignes as $l) {
            $parRd[$l['ligne_rd']] = $l;
        }

        /** @var array<int, int> $depths */
        $depths = [];
        $calc = static function (int $rd) use (&$calc, &$depths, $parRd): int {
            if (isset($depths[$rd])) {
                return $depths[$rd];
            }
            // Garde anti-cycle pendant la descente.
            $depths[$rd] = 0;
            $ligne = $parRd[$rd] ?? null;
            if ($ligne === null) {
                return 0;
            }
            $parent = $ligne['parent_ligne_rd'];
            if ($parent === null || $parent <= 0 || !isset($parRd[$parent])) {
                return $depths[$rd] = 0;
            }

            return $depths[$rd] = $calc($parent) + 1;
        };

        foreach ($lignes as $i => $l) {
            $lignes[$i]['niveau'] = $calc($l['ligne_rd']);
        }

        return $lignes;
    }

    private static function premierParentLigne(string $parentLigneRd): ?int
    {
        $parts = preg_split('/[,\s]+/', trim($parentLigneRd)) ?: [];
        foreach ($parts as $p) {
            if ($p !== '' && ctype_digit($p)) {
                return (int) $p;
            }
        }

        return null;
    }
}
