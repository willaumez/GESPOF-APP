<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

enum CategorieExtraction: string
{
    case RECETTES = 'RECETTES';
    case DEPENSES = 'DEPENSES';
    case AUTRES = 'AUTRES';

    public function libelle(): string
    {
        return match ($this) {
            self::RECETTES => 'Recettes',
            self::DEPENSES => 'Dépenses',
            self::AUTRES => 'Autres sources',
        };
    }

    public function slug(): string
    {
        return match ($this) {
            self::RECETTES => 'recettes',
            self::DEPENSES => 'depenses',
            self::AUTRES => 'autres',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        return match (strtolower(trim($slug))) {
            'recettes', 'recette', 'RECETTES' => self::RECETTES,
            'depenses', 'dépenses', 'depense', 'DEPENSES' => self::DEPENSES,
            'autres', 'autre', 'AUTRES' => self::AUTRES,
            default => self::tryFrom(strtoupper($slug)),
        };
    }
}
