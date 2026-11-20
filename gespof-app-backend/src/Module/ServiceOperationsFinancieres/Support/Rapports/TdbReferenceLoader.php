<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Rapports;

/**
 * Charge les tableaux de référence TDB (CSV 66–69) pour structure + valeurs de contrôle.
 */
final class TdbReferenceLoader
{
    /**
     * @return array{
     *   recettes: list<array<string, mixed>>,
     *   depenses: list<array<string, mixed>>,
     *   financement: list<array<string, mixed>>,
     *   complements: list<array<string, mixed>>
     * }
     */
    public static function charger(string $dirListes): array
    {
        return [
            'recettes' => self::extraireLignesMontant($dirListes.'/66-tdb-recettes.csv', [
                'Douanes', 'Impôts', 'Pétrole', 'Total général',
            ]),
            'depenses' => self::extraireLignesMontant($dirListes.'/67-tdb-depenses.csv'),
            'financement' => self::extraireLignesMontant($dirListes.'/68-tdb-financement.csv'),
            'complements' => self::extraireLignesMontant($dirListes.'/69-tdb-complements.csv'),
        ];
    }

    /**
     * @param list<string>|null $filtreLibelles
     *
     * @return list<array{libelle: string, valeur: string, section?: string}>
     */
    private static function extraireLignesMontant(string $chemin, ?array $filtreLibelles = null): array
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
        $section = '';
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $a = trim((string) ($row[1] ?? ''));
            $b = trim((string) ($row[2] ?? ''));
            if ($a !== '' && $b === '' && preg_match('/^\d+\./', $a)) {
                $section = $a;
                continue;
            }
            if ($a === '' || $b === '') {
                continue;
            }
            $num = self::parseNombre($b);
            if ($num === null) {
                continue;
            }
            if ($filtreLibelles !== null && !in_array($a, $filtreLibelles, true)) {
                continue;
            }
            $out[] = [
                'libelle' => $a,
                'valeur' => $num,
                'section' => $section,
            ];
        }
        fclose($fh);

        return $out;
    }

    private static function parseNombre(string $brut): ?string
    {
        $s = str_replace(["\u{00A0}", ' '], '', $brut);
        $s = str_replace(',', '.', $s);
        if (!is_numeric($s)) {
            return null;
        }

        return bcadd((string) $s, '0', 6);
    }
}
