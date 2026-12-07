<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support;

/**
 * Codes SROT SOURCE = IMPOTS (nomenclature recettes, lot 7 / E-04).
 *
 * @phpstan-type LigneImpot array{code: string, libelle: string, ligne_rd: int}
 */
final class ImpotsNomenclature
{
    /** @var list<LigneImpot>|null */
    private static ?array $cache = null;

    /**
     * @return list<LigneImpot>
     */
    public static function lignes(?string $cheminCsv = null): array
    {
        if (self::$cache !== null && $cheminCsv === null) {
            return self::$cache;
        }

        $chemin = $cheminCsv ?? \dirname(__DIR__, 6).'/resources/sof/parametrable/listes/10-nomenclature-srot-recettes.csv';
        if (!is_file($chemin)) {
            throw new \RuntimeException('Nomenclature recettes introuvable : '.$chemin);
        }

        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            throw new \RuntimeException('Lecture impossible : '.$chemin);
        }

        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $source = trim((string) ($row[6] ?? ''));
            $code = trim((string) ($row[1] ?? ''));
            if ($source !== 'IMPOTS' || $code === '') {
                continue;
            }
            $out[] = [
                'code' => $code,
                'libelle' => trim((string) ($row[2] ?? $code)),
                'ligne_rd' => (int) ($row[0] ?? 0),
            ];
        }
        fclose($fh);

        if ($cheminCsv === null) {
            self::$cache = $out;
        }

        return $out;
    }
}
