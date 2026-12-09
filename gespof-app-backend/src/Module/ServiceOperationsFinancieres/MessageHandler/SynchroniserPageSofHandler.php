<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Module\ServiceOperationsFinancieres\Message\SynchroniserPageSofMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SynchroniserPageSofHandler
{
    public function __construct(
        private readonly PrechargementSofService $prechargement,
    ) {
    }

    public function __invoke(SynchroniserPageSofMessage $message): void
    {
        $this->prechargement->synchroniserPage($message);
    }
}
