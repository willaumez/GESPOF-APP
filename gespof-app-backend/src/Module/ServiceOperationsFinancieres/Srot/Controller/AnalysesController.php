<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Controller;

use App\Module\ServiceOperationsFinancieres\Srot\Service\AnalysesService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/analyses')]
#[IsGranted('ROLE_AGENT_SOF')]
final class AnalysesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly AnalysesService $analysesService,
    ) {
    }

    #[Route('', name: 'sof_analyses_catalogue', methods: ['GET'])]
    public function catalogue(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'analyses' => $this->analysesService->catalogue(),
        ]));
    }

    #[Route('/{analyse}', name: 'sof_analyses_obtenir', methods: ['GET'], requirements: ['analyse' => '[a-z0-9\-]+'])]
    public function obtenir(string $analyse, Request $request): JsonResponse
    {
        return $this->run(function () use ($analyse, $request) {
            $exercice = $request->query->get('exercice');
            $mois = $request->query->get('mois');
            $reference = filter_var($request->query->get('reference', false), FILTER_VALIDATE_BOOLEAN);

            return new JsonResponse($this->analysesService->obtenir(
                $analyse,
                $exercice !== null && $exercice !== '' ? (int) $exercice : null,
                $mois !== null && $mois !== '' ? (int) $mois : null,
                $reference,
            ));
        });
    }
}
