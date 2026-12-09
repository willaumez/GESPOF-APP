<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Enum;

enum ModeFeuilleImport: string
{
    /** Première feuille non vide du classeur. */
    case PREMIERE = 'premiere';
    /** Feuille dont le nom correspond (ex. « Données »). */
    case NOM_EXACT = 'nom_exact';
    /** Une feuille par mois (balance). */
    case PAR_MOIS = 'par_mois';
    /** Toutes les feuilles au même format (mouvements F1 × 3). */
    case TOUTES = 'toutes';
}