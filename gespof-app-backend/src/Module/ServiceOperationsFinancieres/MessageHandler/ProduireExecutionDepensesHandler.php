<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Message\ProduireExecutionDepensesMessage;
use App\Module\ServiceOperationsFinancieres\Service\ExecutionDepensesProductionService;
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
