<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum OrigineSyncExtraction: string
{
    case SCHEDULED = 'SCHEDULED';
    case RESUME = 'RESUME';
    case MANUAL = 'MANUAL';
}
