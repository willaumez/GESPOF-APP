<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Event;

/**
 * Une version d'une table de décision (fléchage) vient d'être publiée : les résultats calculés
 * avec la version précédente, à partir de $dateEffet, ne sont plus à jour.
 */
final class TableFlechagePubliee
{
    public function __construct(
        public readonly string $table,
        public readonly int $numero,
        public readonly \DateTimeImmutable $dateEffet,
    ) {
    }
}
