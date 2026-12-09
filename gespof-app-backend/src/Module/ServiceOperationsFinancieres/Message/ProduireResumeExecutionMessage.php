<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

final class ProduireResumeExecutionMessage
{
    public function __construct(
        public readonly int $productionId,
    ) {
    }
}
