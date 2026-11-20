<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Rapports;

/**
 * Charge les onglets DGBFiP de référence (CSV 70–75) — lot 12.
 */
final class DgbfipCsvLoader
{
    /**
     * @return list<array{article: string, libelle: string, lfi: string, execution: string, taux: ?string}>
     */
    public static function recettesMai(string $chemin): array
    {
        return self::lireTableauSimple($chemin, [
            'article' => 1,
            'libelle' => 2,
            'lfi' => 3,
            'execution' => 4,
            'taux' => 5,
        ]);
    }

    /**
     * @return list<array{libelle: string, lfi: string, ordonnancements: string, taux: ?string, reglements: string}>
     */
    public static function depensesMai(string $chemin): array
    {
        return self::lireTableauSimple($chemin, [
            'libelle' => 1,
            'lfi' => 2,
            'ordonnancements' => 3,
            'taux' => 4,
            'reglements' => 5,
        ]);
    }

    /**
     * @return list<array{libelle: string, lfi: string, execution: string, taux: ?string}>
     */
    public static function tresorerieMai(string $chemin): array
    {
        return self::lireTableauSimple($chemin, [
            'libelle' => 1,
            'lfi' => 2,
            'execution' => 3,
            'taux' => 4,
        ]);
    }

    /**
     * @return list<array{libelle: string, lfi: string, execution: string, taux: ?string}>
     */
    public static function casMai(string $chemin): array
    {
        return self::tresorerieMai($chemin);
    }

    /**
     * @return list<array{article: string, beneficiaires: string, nature: string, lfi: string, execution: string, taux: ?string}>
     */
    public static function adpMai(string $chemin): array
    {
        return self::lireTableauSimple($chemin, [
            'article' => 1,
            'beneficiaires' => 2,
            'nature' => 3,
            'lfi' => 4,
            'execution' => 5,
            'taux' => 6,
        ]);
    }

    /**
     * Correspondance article DGBFiP → libellé RD (CSV 75, col A = code article).
     *
     * @return array<string, string>
     */
    public static function mappingArticlesRd(string $chemin): array
    {
        if (!is_file($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $code = trim((string) ($row[1] ?? ''));
            $lib = trim((string) ($row[3] ?? ''));
            if ($code === '' || $lib === '') {
                continue;
            }
            $out[$code] = $lib;
        }
        fclose($fh);

        return $out;
    }

    /**
     * @param array<string, int> $cols
     *
     * @return list<array<string, mixed>>
     */
    private static function lireTableauSimple(string $chemin, array $cols): array
    {
        if (!is_file($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $item = [];
            $vide = true;
            foreach ($cols as $cle => $idx) {
                $v = trim((string) ($row[$idx] ?? ''));
                if ($v !== '') {
                    $vide = false;
                }
                if (in_array($cle, ['lfi', 'execution', 'ordonnancements', 'reglements', 'taux'], true)) {
                    $item[$cle] = self::parseNombre($v);
                } else {
                    $item[$cle] = $v;
                }
            }
            if ($vide || (($item['libelle'] ?? $item['article'] ?? '') === '')) {
                continue;
            }
            $out[] = $item;
        }
        fclose($fh);

        return $out;
    }

    private static function parseNombre(string $brut): ?string
    {
        if ($brut === '') {
            return null;
        }
        $s = str_replace(["\u{00A0}", ' ', '%'], '', $brut);
        $s = str_replace(',', '.', $s);
        if (!is_numeric($s)) {
            return null;
        }

        return bcadd((string) $s, '0', 6);
    }
}
