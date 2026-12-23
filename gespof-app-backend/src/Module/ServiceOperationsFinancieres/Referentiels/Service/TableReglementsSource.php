<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\SourceTableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableReglementsCalcul;

/**
 * La table REGLEMENTS appliquée par le moteur vient du référentiel « Règlements sur ordonnances » :
 * règlements sur ordonnances et avances au budget (natures ≥ 100) lisent les mêmes règles.
 */
final class TableReglementsSource implements SourceTableDecision
{
    public function __construct(
        private readonly ReferentielReglementsRepository $repository,
    ) {
    }

    public function code(): string
    {
        return TableReglementsCalcul::CODE_TABLE;
    }

    public function compiler(): TableDecision
    {
        return TableReglementsCalcul::table($this->repository->dansLOrdre());
    }
}
