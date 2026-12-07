<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

/**
 * Catalogue des lignes du résumé des flux (variantes standard / titrisation).
 */
final class ResumeExecutionCatalogue
{
    /**
     * @return list<array{code: string, libelle: string, niveau: int, gras: bool}>
     */
    public static function lignesFlux(string $variante = 'titrisation'): array
    {
        $base = [
            ['code' => 'REC_BUD', 'libelle' => 'Recettes budgétaires', 'niveau' => 0, 'gras' => true],
            ['code' => 'DEP_BUD', 'libelle' => 'Dépenses budgétaires', 'niveau' => 0, 'gras' => true],
            ['code' => 'SOLDE_A', 'libelle' => 'Solde A', 'niveau' => 0, 'gras' => true],
            ['code' => 'CF', 'libelle' => 'Charges financières de la dette', 'niveau' => 1, 'gras' => false],
            ['code' => 'SOLDE_B', 'libelle' => 'Solde B', 'niveau' => 0, 'gras' => true],
            ['code' => 'FIN', 'libelle' => 'Financement', 'niveau' => 0, 'gras' => true],
            ['code' => 'BTA', 'libelle' => 'BTA nets', 'niveau' => 1, 'gras' => false],
            ['code' => 'OTA', 'libelle' => 'OTA', 'niveau' => 1, 'gras' => false],
            ['code' => 'TRES', 'libelle' => 'Charges de trésorerie', 'niveau' => 0, 'gras' => true],
            ['code' => 'SOLDE_C', 'libelle' => 'Solde C', 'niveau' => 0, 'gras' => true],
        ];
        if ($variante !== 'titrisation') {
            return $base;
        }

        $extra = [
            ['code' => 'BTA_COUR', 'libelle' => 'Courant', 'niveau' => 2, 'gras' => false],
            ['code' => 'BTA_TIT', 'libelle' => 'Titrisation et reprofilage', 'niveau' => 2, 'gras' => false],
            ['code' => 'OTA_COUR', 'libelle' => 'Courant', 'niveau' => 2, 'gras' => false],
            ['code' => 'OTA_TIT', 'libelle' => 'Titrisation et reprofilage', 'niveau' => 2, 'gras' => false],
            ['code' => 'CF_COUR', 'libelle' => 'Courant', 'niveau' => 2, 'gras' => false],
            ['code' => 'CF_TIT', 'libelle' => 'Titrisation et reprofilage', 'niveau' => 2, 'gras' => false],
        ];

        return array_merge($base, $extra);
    }
}
