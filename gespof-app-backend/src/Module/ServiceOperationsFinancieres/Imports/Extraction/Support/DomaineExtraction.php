<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

/**
 * @deprecated Utiliser CategorieExtraction. Conservé comme alias de sérialisation.
 */
enum DomaineExtraction: string
{
    case RECETTES = 'RECETTES';
    case DEPENSES = 'DEPENSES';
    case EXECUTION = 'EXECUTION';
    case AUTRES = 'AUTRES';

    public function libelle(): string
    {
        return match ($this) {
            self::RECETTES => 'Recettes',
            self::DEPENSES => 'Dépenses',
            self::EXECUTION => 'Exécution',
            self::AUTRES => 'Autres sources',
        };
    }

    public static function depuisCategorie(CategorieExtraction $categorie): self
    {
        return match ($categorie) {
            CategorieExtraction::RECETTES => self::RECETTES,
            CategorieExtraction::DEPENSES => self::DEPENSES,
            CategorieExtraction::AUTRES => self::AUTRES,
        };
    }
}
