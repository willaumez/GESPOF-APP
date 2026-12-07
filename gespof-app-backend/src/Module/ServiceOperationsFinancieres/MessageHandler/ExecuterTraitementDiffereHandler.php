<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use App\Module\ServiceOperationsFinancieres\Message\ExecuterTraitementDiffereMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ExecuterTraitementDiffereHandler
{
    public function __construct(
        private readonly TraitementDiffereService $traitementDiffereService,
    ) {
    }

    public function __invoke(ExecuterTraitementDiffereMessage $message): void
    {
        $this->traitementDiffereService->executer($message->traitementId);
    }
}
