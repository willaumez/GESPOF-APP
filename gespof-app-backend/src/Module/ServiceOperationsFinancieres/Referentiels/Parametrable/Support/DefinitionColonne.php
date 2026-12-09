<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;

/** Description d'une colonne pour le moteur (hors Doctrine). */
final readonly class DefinitionColonne
{
    public function __construct(
        public string $code,
        public RoleColonneReferentiel $role,
        public TypeColonneReferentiel $type = TypeColonneReferentiel::TEXTE,
        public ?string $expression = null,
        public int $ordre = 0,
    ) {
    }
}
