<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Shared\Exception\DonneesInvalidesException;

/** Date d'import illisible (voir DateCellule) ; porte la valeur lue. */
final class DateIllisibleException extends DonneesInvalidesException
{
    public function __construct(public readonly string $valeur)
    {
        parent::__construct(sprintf('Date illisible « %s ».', $valeur));
    }
}
