<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Execution\Service\RapProductionService;
use App\Module\ServiceOperationsFinancieres\Message\ProduireEtatFinalRapMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ProduireEtatFinalRapHandler
{
    public function __construct(
        private readonly RapProductionService $rapProductionService,
    ) {
    }

    public function __invoke(ProduireEtatFinalRapMessage $message): void
    {
        $this->rapProductionService->executerFinal($message->productionId);
    }
}
