<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum TypeColonneReferentiel: string
{
    case TEXTE = 'texte';
    case ENTIER = 'entier';
    case DECIMAL = 'decimal';
    case MONTANT = 'montant';
    case DATE = 'date';
    case BOOLEEN = 'booleen';
    case LISTE = 'liste';
    case REFERENCE = 'reference';
}
