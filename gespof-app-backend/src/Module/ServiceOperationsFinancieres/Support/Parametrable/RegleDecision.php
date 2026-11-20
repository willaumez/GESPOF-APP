<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;

/** Une règle de table de décision (hors Doctrine). */
final readonly class RegleDecision
{
    /**
     * @param array<string, string> $cellules code colonne → cellule brute
     */
    public function __construct(
        public int $priorite,
        public VarianteRegle $variante,
        public array $cellules,
        public ?string $motif = null,
        public ?string $cle = null,
    ) {
    }
}
