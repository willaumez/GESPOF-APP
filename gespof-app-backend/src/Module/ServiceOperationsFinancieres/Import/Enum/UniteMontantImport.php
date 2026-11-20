<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Import\Enum;

enum UniteMontantImport: string
{
    case FCFA = 'FCFA';
    case MILLIONS = 'millions';
}