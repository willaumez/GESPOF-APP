<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionDepensesProductionService;
use App\Module\ServiceOperationsFinancieres\Message\ProduireExecutionDepensesMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ProduireExecutionDepensesHandler
{
    public function __construct(
        private readonly ExecutionDepensesProductionService $productionService,
    ) {
    }

    public function __invoke(ProduireExecutionDepensesMessage $message): void
    {
        $this->productionService->executer($message->productionId);
    }
}
