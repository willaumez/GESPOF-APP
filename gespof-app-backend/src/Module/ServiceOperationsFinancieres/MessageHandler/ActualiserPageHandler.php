<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\MessageHandler;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageActualisationService;
use App\Module\ServiceOperationsFinancieres\Message\ActualiserPageMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ActualiserPageHandler
{
    public function __construct(
        private readonly PageActualisationService $pageActualisationService,
    ) {
    }

    public function __invoke(ActualiserPageMessage $message): void
    {
        // En cas d'erreur, le job est déjà marqué ERREUR par executer() ; l'exception remonte
        // au worker, qui range le message dans la file `failed` (transport sof_long sans retry).
        $this->pageActualisationService->executer($message->actualisationId);
    }
}
