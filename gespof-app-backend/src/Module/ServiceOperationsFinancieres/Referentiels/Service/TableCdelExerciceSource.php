<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\SourceTableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCreditsDeleguesRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableCreditsDeleguesCalcul;

/**
 * La table CDEL_EXERCICE appliquée par le moteur vient du référentiel « Crédits délégués ».
 */
final class TableCdelExerciceSource implements SourceTableDecision
{
    public function __construct(
        private readonly ReferentielCreditsDeleguesRepository $repository,
    ) {
    }

    public function code(): string
    {
        return TableCreditsDeleguesCalcul::TABLE_EXERCICE;
    }

    public function compiler(): TableDecision
    {
        return TableCreditsDeleguesCalcul::tableExercice($this->repository->exceptions());
    }
}
