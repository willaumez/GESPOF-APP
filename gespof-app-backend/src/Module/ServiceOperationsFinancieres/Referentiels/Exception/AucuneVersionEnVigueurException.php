<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Exception;

use App\Shared\Exception\DonneesInvalidesException;

/**
 * Aucune version publiée d'une table de décision n'est en vigueur à la date demandée
 * (ex. une opération antérieure à la première date d'effet). Le fléchage en fait un
 * « NONE » motivé au lieu d'interrompre tout le traitement.
 */
final class AucuneVersionEnVigueurException extends DonneesInvalidesException
{
    public function __construct(
        public readonly string $table,
        public readonly \DateTimeImmutable $date,
    ) {
        parent::__construct(sprintf(
            'Aucune version en vigueur pour « %s » au %s.',
            $table,
            $date->format('d/m/Y'),
        ));
    }
}
