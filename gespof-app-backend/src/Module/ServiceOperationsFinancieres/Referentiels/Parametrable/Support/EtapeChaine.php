<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

/** Une étape de chaîne de fléchage. */
final readonly class EtapeChaine
{
    /**
     * @param array<string, string> $mappingEntrees CIBLE => expression SOURCE
     */
    public function __construct(
        public int $etape,
        public string $table,
        public array $mappingEntrees,
        public string $sortie,
        public ?string $condition = null,
    ) {
    }
}
