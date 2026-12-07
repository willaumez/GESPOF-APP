<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Enum;

enum UniteMontantImport: string
{
    case FCFA = 'FCFA';
    case MILLIONS = 'millions';
}