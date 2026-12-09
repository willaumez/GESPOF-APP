<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute;

/**
 * Injecte la période SOF active (lot 5) via {@see PeriodeActiveValueResolver}.
 *
 * Résolution : en-tête `X-SOF-Periode: AAAA-MM`, sinon paramètre `periode` / `periode_id`,
 * sinon période courante.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class PeriodeActive
{
}
