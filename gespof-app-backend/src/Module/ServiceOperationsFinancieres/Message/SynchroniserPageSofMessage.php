<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Synchronisation automatique Oracle → PostgreSQL d'une page SOF pour une plage
 * (SynchronisationAutomatiquePageService), envoyée par un cycle de préchargement.
 * $lectureOracleDepuis (ATOM) : début du cycle, seules les lectures Oracle faites depuis sont réutilisées.
 */
final class SynchroniserPageSofMessage
{
    public function __construct(
        public readonly string $pageCode,
        public readonly string $debut,
        public readonly string $fin,
        public readonly string $lectureOracleDepuis,
    ) {
    }
}
