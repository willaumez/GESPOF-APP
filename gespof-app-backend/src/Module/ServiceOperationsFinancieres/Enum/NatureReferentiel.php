<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum NatureReferentiel: string
{
    case LISTE = 'LISTE';
    case TABLE_DECISION = 'TABLE_DECISION';
    case MODELE_GRILLE = 'MODELE_GRILLE';
}
