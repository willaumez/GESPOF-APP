<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum RoleColonneReferentiel: string
{
    case CLE = 'CLE';
    case ATTRIBUT = 'ATTRIBUT';
    case ENTREE = 'ENTREE';
    case DERIVEE = 'DERIVEE';
    case SORTIE = 'SORTIE';
}
