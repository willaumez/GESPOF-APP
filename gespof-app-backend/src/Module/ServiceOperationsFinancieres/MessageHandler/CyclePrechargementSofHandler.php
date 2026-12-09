<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Module\ServiceOperationsFinancieres\Message\CyclePrechargementSofMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CyclePrechargementSofHandler
{
    public function __construct(
        private readonly PrechargementSofService $prechargement,
    ) {
    }

    public function __invoke(CyclePrechargementSofMessage $message): void
    {
        $this->prechargement->executerCycle($message);
    }
}
