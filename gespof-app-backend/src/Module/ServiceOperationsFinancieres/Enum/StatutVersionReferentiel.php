<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum StatutVersionReferentiel: string
{
    case BROUILLON = 'BROUILLON';
    case PUBLIEE = 'PUBLIEE';
    case ARCHIVEE = 'ARCHIVEE';
}
