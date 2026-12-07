<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Lecture seule des tables de décision publiées (remplace le CRUD sof_regle_flechage).
 */
#[Route('/api/v1/sof/referentiel/regles-flechage')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RegleFlechageController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RegleFlechageService $regleFlechageService,
    ) {
    }

    #[Route('/tables-decision', name: 'sof_regles_flechage_tables', methods: ['GET'])]
    public function tablesDecision(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'tables' => $this->regleFlechageService->tablesDecision(),
        ]));
    }

    #[Route('/tester', name: 'sof_regles_flechage_tester', methods: ['POST'])]
    public function tester(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'resultat' => $this->regleFlechageService->tester($this->payload($request)),
        ]));
    }

    #[Route('/couverture', name: 'sof_regles_flechage_couverture', methods: ['GET'])]
    public function couverture(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'couverture' => $this->regleFlechageService->couvertureCorrespondants(),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);
        if (!is_array($donnees)) {
            $donnees = [];
        }

        return $donnees;
    }
}
