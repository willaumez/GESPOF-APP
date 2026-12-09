<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Rejoue, dans un worker Messenger, un appel d'API SOF long mis en attente
 * (voir TraitementDiffereService).
 */
final class ExecuterTraitementDiffereMessage
{
    public function __construct(
        public readonly string $traitementId,
    ) {
    }
}
