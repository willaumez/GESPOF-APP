<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

/**
 * Domaine de rapprochement DOMF / externe : SRP/DRAP pour le pétrole, DRPHP pour les douanes,
 * fichier DGI pour les recettes fiscales.
 */
enum DomaineRapprochement: string
{
    case PETROLE = 'PETROLE';
    case DOUANE = 'DOUANE';
    case FISCAL = 'FISCAL';

    public function libelle(): string
    {
        return match ($this) {
            self::PETROLE => 'Pétrole',
            self::DOUANE => 'Douanes',
            self::FISCAL => 'Recettes fiscales',
        };
    }
}
