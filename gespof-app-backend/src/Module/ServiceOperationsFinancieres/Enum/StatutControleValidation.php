<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

/**
 * Statut d'un contrôle de validation (lot 10 / SPEC §9).
 */
enum StatutControleValidation: string
{
    case OK = 'OK';
    case BLOQUANT = 'BLOQUANT';
    case AVERTISSEMENT = 'AVERTISSEMENT';

    public function libelle(): string
    {
        return match ($this) {
            self::OK => 'OK',
            self::BLOQUANT => 'Bloquant',
            self::AVERTISSEMENT => 'Avertissement',
        };
    }
}
