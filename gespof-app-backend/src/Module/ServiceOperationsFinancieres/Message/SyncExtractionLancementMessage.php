<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Traite un lancement d'extraction Oracle jusqu'à TERMINE / ANNULE (worker Messenger).
 */
final class SyncExtractionLancementMessage
{
    public function __construct(
        public readonly int $lancementId,
        public readonly string $origine = 'SCHEDULED',
        public readonly string $preset = '',
        public readonly string $plageCle = '',
    ) {
    }
}
