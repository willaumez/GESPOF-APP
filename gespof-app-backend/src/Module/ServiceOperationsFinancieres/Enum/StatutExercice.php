<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

/**
 * Statut d'un exercice budgétaire SOF.
 */
enum StatutExercice: string
{
    case OUVERT = 'ouvert';
    case CLOTURE = 'cloture';
    /** Lot 17 — clôture provisoire (bandeau partout ; décembre non publié). */
    case CLOTURE_PROVISOIRE = 'cloture_provisoire';

    public function libelle(): string
    {
        return match ($this) {
            self::OUVERT => 'Ouvert',
            self::CLOTURE => 'Clôturé',
            self::CLOTURE_PROVISOIRE => 'Clôturé (provisoire)',
        };
    }

    public function estVerrouille(): bool
    {
        return $this === self::CLOTURE || $this === self::CLOTURE_PROVISOIRE;
    }
}
