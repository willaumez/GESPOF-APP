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
        self::RECETTES => [LignesSrotNomenclature::RECETTES, 'CORR_R'],
        self::DEPENSES => [LignesSrotNomenclature::DEPENSES, 'CORR_D'],
    ];

    /**
     * @return array<string, string> code → libellé
     */
    public static function libelles(string $sens): array
    {
        [$fichier, $source] = self::FICHIERS[$sens] ?? throw new \InvalidArgumentException(sprintf('Sens inconnu : %s', $sens));

        return LignesSrotNomenclature::libelles($fichier, $source);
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
