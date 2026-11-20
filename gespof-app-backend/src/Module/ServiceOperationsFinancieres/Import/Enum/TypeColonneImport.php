<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Import\Enum;

enum TypeColonneImport: string
{
    case TEXTE = 'texte';
    case ENTIER = 'entier';
    case MONTANT = 'montant';
    case DATE = 'date';
}