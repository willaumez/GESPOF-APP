<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Controller;

use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesManuellesService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/depenses/manuelles')]
#[IsGranted('ROLE_AGENT_SOF')]
final class DepensesManuellesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly DepensesManuellesService $depensesManuellesService,
    ) {
    }

    #[Route('/sync/{exerciceAnnee}', name: 'sof_depenses_manuelles_sync', methods: ['POST'], requirements: [
        'exerciceAnnee' => '\d{4}',
    ])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function synchroniser(int $exerciceAnnee): JsonResponse
    {
        return $this->run(function () use ($exerciceAnnee) {
            $this->depensesManuellesService->synchroniserMontantsManuels($exerciceAnnee);

            return new JsonResponse([
                'ok' => true,
                'exercice_annee' => $exerciceAnnee,
                'imputations' => $this->depensesManuellesService->obtenir($exerciceAnnee, 'IMPUTATIONS'),
            ]);
        });
    }

    #[Route('/initialiser/{exerciceAnnee}/{mois}', name: 'sof_depenses_manuelles_initialiser', methods: ['POST'], requirements: [
        'exerciceAnnee' => '\d{4}',
        'mois' => '([1-9]|1[0-2])',
    ])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function initialiser(int $exerciceAnnee, int $mois): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->depensesManuellesService->initialiserMois($exerciceAnnee, $mois),
        ));
    }

    #[Route('/controle/{exerciceAnnee}', name: 'sof_depenses_manuelles_controle', methods: ['GET'], requirements: [
        'exerciceAnnee' => '\d{4}',
    ])]
    public function controle(int $exerciceAnnee): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->depensesManuellesService->controle($exerciceAnnee),
        ));
    }

    #[Route('/{exerciceAnnee}/{type}', name: 'sof_depenses_manuelles_obtenir', methods: ['GET'], requirements: [
        'exerciceAnnee' => '\d{4}',
        'type' => '[A-Z0-9_]+',
    ])]
    public function obtenir(int $exerciceAnnee, string $type): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'grille' => $this->depensesManuellesService->obtenir($exerciceAnnee, $type),
        ]));
    }

    #[Route('/{exerciceAnnee}/{type}', name: 'sof_depenses_manuelles_enregistrer', methods: ['PUT'], requirements: [
        'exerciceAnnee' => '\d{4}',
        'type' => '[A-Z0-9_]+',
    ])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrer(int $exerciceAnnee, string $type, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'grille' => $this->depensesManuellesService->enregistrer(
                $exerciceAnnee,
                $type,
                $this->payload($request),
            ),
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return \is_array($donnees) ? $donnees : [];
    }
}
