<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageActualisationService;
use App\Module\ServiceOperationsFinancieres\Message\RelireOraclePageMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RelireOraclePageHandler
{
    public function __construct(
        private readonly PageActualisationService $pageActualisationService,
    ) {
    }

    public function __invoke(RelireOraclePageMessage $message): void
    {
        $this->pageActualisationService->executer($message->actualisationId, relireOracle: true);
    }
}
