<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Attribute;

/**
 * Marque une route API SOF qui doit enregistrer l'activité sync pour les presets donnés.
 * Complété / remplacé par le header X-SOF-Sync-Presets côté FE.
 *
 * @param list<string> $presets
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final class SofTrackSyncActivite
{
    /**
     * @param list<string> $presets
     */
    public function __construct(
        public readonly array $presets = [],
    ) {
    }
}
