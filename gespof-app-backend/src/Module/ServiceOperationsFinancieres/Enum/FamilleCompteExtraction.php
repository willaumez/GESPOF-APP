<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

/**
 * Familles du référentiel unique « Comptes d'extraction » (§6.2).
 */
enum FamilleCompteExtraction: string
{
    case DOUANE = 'DOUANE';
    case PETROLE = 'PETROLE';
    case TVA = 'TVA';
    case AVANCES = 'AVANCES';
    case CREDITS_DELEGUES = 'CREDITS_DELEGUES';
    case RECETTES_FISCALES = 'RECETTES_FISCALES';
    case MOUVEMENTS_FONDS = 'MOUVEMENTS_FONDS';
    case FICHES_COMPTES = 'FICHES_COMPTES';
    case DEVERSEMENTS = 'DEVERSEMENTS';

    public function libelle(): string
    {
        return match ($this) {
            self::DOUANE => 'Douanes',
            self::PETROLE => 'Pétrole',
            self::TVA => 'TVA',
            self::AVANCES => 'Avances',
            self::CREDITS_DELEGUES => 'Crédits délégués',
            self::RECETTES_FISCALES => 'Recettes fiscales',
            self::MOUVEMENTS_FONDS => 'Mouvements de fonds',
            self::FICHES_COMPTES => 'Fiches de comptes',
            self::DEVERSEMENTS => 'Déversements',
        };
    }
}
