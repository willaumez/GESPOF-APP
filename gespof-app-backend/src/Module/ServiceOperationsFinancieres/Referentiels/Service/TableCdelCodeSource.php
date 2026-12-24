<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\SourceTableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCreditsDeleguesRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableCreditsDeleguesCalcul;

/**
 * La table CDEL_CODE appliquée par le moteur vient du référentiel « Crédits délégués ».
 */
final class TableCdelCodeSource implements SourceTableDecision
{
    public function __construct(
        private readonly ReferentielCreditsDeleguesRepository $repository,
    ) {
    }

    public function code(): string
    {
        return TableCreditsDeleguesCalcul::TABLE_CODE;
    }

    public function compiler(): TableDecision
    {
        return TableCreditsDeleguesCalcul::tableCode($this->repository->lignes());
    }
}
