<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Shared\Exception\DonneesInvalidesException;

/** Chargement arrêté par « Tout annuler » : le résultat de la lecture en cours est jeté. */
final class ChargementAnnuleException extends DonneesInvalidesException
{
    public function __construct()
    {
        parent::__construct('Chargement annulé.');
    }
}
