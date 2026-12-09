<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Comme {@see ActualiserPageMessage}, mais en relisant Oracle pour chaque preset au lieu de
 * réutiliser une lecture récente (bouton « Relire Oracle maintenant », ?relire_oracle=1).
 * Message distinct : ActualiserPageMessage reste inchangé pour les messages déjà en file.
 */
final class RelireOraclePageMessage
{
    public function __construct(
        public readonly int $actualisationId,
    ) {
    }
}
