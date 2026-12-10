<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\CompletudeReferentielsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/referentiel')]
#[IsGranted('ROLE_AGENT_SOF')]
final class CompletudeReferentielsController extends AbstractController
{
    public function __construct(
        private readonly CompletudeReferentielsService $completudeReferentielsService,
    ) {
    }

    #[Route('/completude', name: 'sof_referentiel_completude', methods: ['GET'])]
    public function obtenir(): JsonResponse
    {
        return new JsonResponse($this->completudeReferentielsService->obtenir());
    }
}
