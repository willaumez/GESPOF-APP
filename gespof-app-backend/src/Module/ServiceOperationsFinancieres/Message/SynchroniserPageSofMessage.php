<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Synchronisation automatique Oracle → PostgreSQL d'une page SOF pour une plage
 * (SynchronisationAutomatiquePageService), envoyée par un cycle de préchargement.
 * $lectureOracleDepuis (ATOM) : début du cycle, seules les lectures Oracle faites depuis sont réutilisées.
 *
 * $utilisateurId : chargement demandé par la plage affichée de cet utilisateur (file prioritaire) ;
 * null : cycle automatique. Absent des messages mis en file avant son ajout : lire avec « ?? null ».
 */
final class SynchroniserPageSofMessage
{
    public function __construct(
        public readonly string $pageCode,
        public readonly string $debut,
        public readonly string $fin,
        public readonly string $lectureOracleDepuis,
        public readonly ?int $utilisateurId = null,
    ) {
    }
}
