<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Parametrable;

/**
 * Charge la nomenclature SROT (composition signée) depuis les CSV listes.
 *
 * Source de vérité des totaux : composition, jamais l'arbre parent/enfant.
 *
 * @phpstan-type LigneNomenclature array{
 *   ligne_rd: int,
 *   code: string,
 *   libelle: string,
 *   type: string,
 *   composition: string,
 *   code_tofe: string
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
            'RECETTE' => self::lire($base.'/10-nomenclature-srot-recettes.csv'),
            'DEPENSE' => self::lire($base.'/11-nomenclature-srot-depenses.csv'),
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
            $out[] = [
                'ligne_rd' => $ligneRd,
                'code' => trim((string) ($row[$map['code'] ?? 1] ?? '')),
                'libelle' => trim((string) ($row[$map['libelle'] ?? 2] ?? '')),
                'type' => $type,
                'composition' => trim((string) ($row[$map['composition'] ?? 5] ?? '')),
                'code_tofe' => trim((string) ($row[$map['code_tofe_corrige'] ?? $map['code_tofe'] ?? 9] ?? '')),
            ];
        }
        fclose($fh);

        return $out;
    }
}
