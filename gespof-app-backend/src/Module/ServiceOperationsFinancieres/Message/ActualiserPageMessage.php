<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Exécute un job « Actualiser » de page SOF (sof_page_actualisation) dans un worker Messenger.
 */
final class ActualiserPageMessage
{
    public function __construct(
        public readonly int $actualisationId,
    ) {
    }
}
