<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Controller;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service\DgiDrhpService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/recettes/dgi/drhp')]
#[IsGranted('ROLE_AGENT_SOF')]
final class DgiDrhpController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly DgiDrhpService $dgiDrhpService,
    ) {
    }

    #[Route('', name: 'sof_dgi_drhp_get', methods: ['GET'])]
    public function obtenir(Request $request): JsonResponse
    {
        $exercice = (int) $request->query->get('exercice', 2025);

        return $this->run(fn () => new JsonResponse($this->dgiDrhpService->obtenir($exercice)));
    }

    #[Route('', name: 'sof_dgi_drhp_put', methods: ['PUT'])]
    public function enregistrer(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = json_decode($request->getContent(), true);
            $payload = \is_array($payload) ? $payload : [];
            $exercice = (int) ($payload['exercice'] ?? 2025);
            $lignes = isset($payload['lignes']) && \is_array($payload['lignes']) ? $payload['lignes'] : [];

            return new JsonResponse($this->dgiDrhpService->enregistrer($exercice, $lignes));
        });
    }

    #[Route('/reference-2025', name: 'sof_dgi_drhp_ref', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function reference2025(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->dgiDrhpService->chargerReference2025()));
    }
}
