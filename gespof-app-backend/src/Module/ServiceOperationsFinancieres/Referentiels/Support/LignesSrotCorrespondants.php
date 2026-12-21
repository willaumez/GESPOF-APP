<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

/**
 * Lignes de la Nomenclature SROT que les correspondants peuvent alimenter, dans son ordre : source
 * CORR_R en recettes, source contenant CORR_D en dépenses.
 *
 * Lues dans les listes CSV de la nomenclature, comme le RD Model : les codes AZ, AAA, AAB, AAC et
 * AAD existent dans les deux sens avec un sens différent, et la table des rubriques de recettes ne
 * les porte pas.
 */
final class LignesSrotCorrespondants
{
    public const RECETTES = 'R';
    public const DEPENSES = 'D';

    private const FICHIERS = [
        self::RECETTES => ['10-nomenclature-srot-recettes.csv', 'CORR_R'],
        self::DEPENSES => ['11-nomenclature-srot-depenses.csv', 'CORR_D'],
    ];

    /** @var array<string, array<string, string>> sens → code → libellé */
    private static array $cache = [];

    /**
     * @return array<string, string> code → libellé
     */
    public static function libelles(string $sens): array
    {
        if (isset(self::$cache[$sens])) {
            return self::$cache[$sens];
        }
        [$fichier, $source] = self::FICHIERS[$sens] ?? throw new \InvalidArgumentException(sprintf('Sens inconnu : %s', $sens));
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
                $lignes[$code] = ltrim(trim((string) ($l['libelle'] ?? '')), '. -');
            }
        }
        fclose($fh);

        return self::$cache[$sens] = $lignes;
    }

    public static function existe(string $sens, string $code): bool
    {
        return isset(self::libelles($sens)[$code]);
    }

    /**
     * @return list<array{code: string, libelle: string}>
     */
    public static function options(string $sens): array
    {
        $out = [];
        foreach (self::libelles($sens) as $code => $libelle) {
            $out[] = ['code' => (string) $code, 'libelle' => $libelle];
        }

        return $out;
    }
}
