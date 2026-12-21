<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Préchargement dans sof.oracle.cache d'une lecture Oracle faite à l'ouverture d'une page
 * (douanes, pétrole, TVA, états de liquidation), envoyé par un cycle de préchargement.
 * $cible : PrechargeurLecturesOracle::CIBLES ; $lectureOracleDepuis (ATOM) : début du cycle.
 *
 * $utilisateurId : chargement demandé par la plage affichée de cet utilisateur (file prioritaire) ;
 * null : cycle automatique. Absent des messages mis en file avant son ajout : lire avec « ?? null ».
 */
final class PrechargerLectureOracleMessage
{
    public function __construct(
        public readonly string $cible,
        public readonly string $debut,
        public readonly string $fin,
        public readonly string $lectureOracleDepuis,
        public readonly ?int $utilisateurId = null,
    ) {
    }
}
