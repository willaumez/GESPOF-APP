<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Message\ExecuterTraitementDiffereMessage;
use App\Module\ServiceOperationsFinancieres\Service\TraitementDiffere\TraitementDiffereService;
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
