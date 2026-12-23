<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

/**
 * Feuilles d'une Nomenclature SROT dont la source contient un code (CORR_R, MANUELLES…), dans l'ordre
 * de la nomenclature, sans le point de niveau du libellé. Lues dans les listes CSV, comme le RD
 * Model : la table des rubriques ne porte pas la source.
 */
final class LignesSrotNomenclature
{
    public const RECETTES = '10-nomenclature-srot-recettes.csv';
    public const DEPENSES = '11-nomenclature-srot-depenses.csv';

    /** @var array<string, list<array{ligne_rd: int, code: string, libelle: string}>> fichier|source → feuilles */
    private static array $cache = [];

    /**
     * @return array<string, string> code → libellé
     */
    public static function libelles(string $fichier, string $source): array
    {
        $out = [];
        foreach (self::lignes($fichier, $source) as $l) {
            $out[$l['code']] = $l['libelle'];
        }

        return $out;
    }

    /**
     * Feuilles avec leur numéro de ligne (ligne_rd), dans l'ordre de la nomenclature.
     *
     * @return list<array{ligne_rd: int, code: string, libelle: string}>
     */
    public static function lignes(string $fichier, string $source): array
    {
        $cle = $fichier.'|'.$source;
        if (isset(self::$cache[$cle])) {
            return self::$cache[$cle];
        }
        $chemin = \dirname(__DIR__, 5).'/resources/sof/parametrable/listes/'.$fichier;
        $fh = is_readable($chemin) ? fopen($chemin, 'rb') : false;
        if ($fh === false) {
            throw new \RuntimeException('Nomenclature SROT introuvable : '.$chemin);
        }
        $entetes = array_map(
            static fn (mixed $c): string => trim((string) $c, " \t\u{FEFF}"),
            fgetcsv($fh, 0, ';', '"', '\\') ?: [],
        );
        $lignes = [];
        while (($valeurs = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $l = array_combine($entetes, array_pad(array_slice($valeurs, 0, count($entetes)), count($entetes), ''));
            $code = trim((string) ($l['code'] ?? ''));
            if ($code !== '' && trim((string) ($l['type'] ?? '')) === 'FEUILLE' && str_contains((string) ($l['source'] ?? ''), $source)) {
                $lignes[] = [
                    'ligne_rd' => (int) ($l['ligne_rd'] ?? 0),
                    'code' => $code,
                    'libelle' => ltrim(trim((string) ($l['libelle'] ?? '')), '. -'),
                ];
            }
        }
        fclose($fh);

        return self::$cache[$cle] = $lignes;
    }

    /**
     * @return list<array{code: string, libelle: string}>
     */
    public static function options(string $fichier, string $source): array
    {
        $out = [];
        foreach (self::libelles($fichier, $source) as $code => $libelle) {
            $out[] = ['code' => (string) $code, 'libelle' => $libelle];
        }

        return $out;
    }
}
