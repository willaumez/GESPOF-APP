<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Execution\Service\ResumeExecutionService;
use App\Module\ServiceOperationsFinancieres\Message\ProduireResumeExecutionMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ProduireResumeExecutionHandler
{
    public function __construct(
        private readonly ResumeExecutionService $resumeExecutionService,
    ) {
    }

    public function __invoke(ProduireResumeExecutionMessage $message): void
    {
        $this->resumeExecutionService->executer($message->productionId);
    }
}
