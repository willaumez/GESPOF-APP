<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

/** Résultat de l'application d'une table de décision. */
final readonly class ResultatApplication
{
    /**
     * @param array<string, string> $sorties
     * @param array<string, mixed>  $contexte
     */
    public function __construct(
        public array $sorties,
        public ?int $priorite,
        public ?string $motif,
        public array $contexte,
        public ?int $versionId = null,
    ) {
    }
}
