<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Execution\Service\RapProductionService;
use App\Module\ServiceOperationsFinancieres\Message\ProduireEtatBrutRapMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ProduireEtatBrutRapHandler
{
    public function __construct(
        private readonly RapProductionService $rapProductionService,
    ) {
    }

    public function __invoke(ProduireEtatBrutRapMessage $message): void
    {
        $this->rapProductionService->executerBrut($message->productionId);
    }
}
