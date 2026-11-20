<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum VarianteRegle: string
{
    case TOUTES = 'TOUTES';
    case COMPAT = 'COMPAT';
    case CORRIGEE = 'CORRIGEE';

    public static function depuisCompatExcel(bool $compatExcel): self
    {
        return $compatExcel ? self::COMPAT : self::CORRIGEE;
    }
}
