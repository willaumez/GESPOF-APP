<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreRetenue;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\SourceMouvementsRetenues;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Source Oracle (IG) des retenues : pas encore branchée. Les retenues sont des écritures d'ordre de
 * la solde, absentes de GTR.DOPE (constaté sur 2023) ; la requête s'écrira à partir du form de la fiche
 * de compte (Sql/retenues-pension-cnamgs-requetes-2025-02.sql).
 */
final class SourceOracleRetenues implements SourceMouvementsRetenues
{
    public function code(): string
    {
        return ParametreRetenue::ORACLE;
    }

    public function disponible(): bool
    {
        return false;
    }

    public function lire(int $annee, int $jusquauMois): array
    {
        throw new DonneesInvalidesException('Source Oracle pas encore disponible.');
    }
}
