<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

final class ProduireExecutionDepensesMessage
{
    public function __construct(
        public readonly int $productionId,
    ) {
    }
}
