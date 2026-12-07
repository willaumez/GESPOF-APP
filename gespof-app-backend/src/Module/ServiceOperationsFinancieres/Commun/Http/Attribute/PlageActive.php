<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute;

/**
 * Injecte la plage topbar SOF (lot 18) via {@see \App\Module\ServiceOperationsFinancieres\Commun\Http\PlageActiveValueResolver}.
 *
 * En-têtes : X-SOF-Date-Debut / X-SOF-Date-Fin (AAAA-MM-JJ), plus X-SOF-Periode pour la période.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class PlageActive
{
}
