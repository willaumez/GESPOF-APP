<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Préchargement dans sof.oracle.cache d'une lecture Oracle faite à l'ouverture d'une page
 * (douanes, pétrole, TVA, états de liquidation), envoyé par un cycle de préchargement.
 * $cible : PrechargeurLecturesOracle::CIBLES ; $lectureOracleDepuis (ATOM) : début du cycle.
 */
final class PrechargerLectureOracleMessage
{
    public function __construct(
        public readonly string $cible,
        public readonly string $debut,
        public readonly string $fin,
        public readonly string $lectureOracleDepuis,
    ) {
    }
}
