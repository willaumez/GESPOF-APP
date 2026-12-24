<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\SourceTableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAvancesBudgetRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableAvancesCalcul;

/**
 * La table ABCD (natures à 2 chiffres d'une avance) appliquée par le moteur vient du référentiel « Avances au budget ».
 */
final class TableAbcdSource implements SourceTableDecision
{
    public function __construct(
        private readonly ReferentielAvancesBudgetRepository $repository,
    ) {
    }

    public function code(): string
    {
        return TableAvancesCalcul::TABLE_ABCD;
    }

    public function compiler(): TableDecision
    {
        return TableAvancesCalcul::tableAbcd($this->repository->naturesActives());
    }
}
