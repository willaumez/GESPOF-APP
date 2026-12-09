<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

enum SourceExtraction: string
{
    case IG = 'IG';
    case DC = 'DC';
    case FICHIER = 'FICHIER';
}
