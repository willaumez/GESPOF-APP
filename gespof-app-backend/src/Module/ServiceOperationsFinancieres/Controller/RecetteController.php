<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Controller;

use App\Module\ServiceOperationsFinancieres\Service\Recette\RecetteRejouerService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/recette')]
#[IsGranted('ROLE_CHEF_SOF')]
final class RecetteController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RecetteRejouerService $recetteRejouerService,
    ) {
    }

    #[Route('', name: 'sof_recette_dernier', methods: ['GET'])]
    public function dernier(Request $request): JsonResponse
    {
        $exercice = (int) ($request->query->get('exercice') ?: 2025);
        $jusquA = (int) ($request->query->get('jusqu_a') ?: 11);

        return $this->run(fn () => new JsonResponse(
            $this->recetteRejouerService->dernierRapport($exercice, $jusquA),
        ));
    }

    #[Route('/rejouer', name: 'sof_recette_rejouer', methods: ['POST'])]
    public function rejouer(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = json_decode($request->getContent(), true);
            $payload = \is_array($payload) ? $payload : [];
            $exercice = (int) ($payload['exercice'] ?? 2025);
            $jusquA = (int) ($payload['jusqu_a'] ?? 11);
            $mode = (string) ($payload['mode'] ?? 'criteres');

            return new JsonResponse(
                $this->recetteRejouerService->rejouer($exercice, $jusquA, $mode),
            );
        });
    }
}
