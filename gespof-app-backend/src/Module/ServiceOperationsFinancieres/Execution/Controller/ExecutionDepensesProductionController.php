<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionDepensesProductionService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/execution/depenses/productions')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ExecutionDepensesProductionController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ExecutionDepensesProductionService $productionService,
    ) {
    }

    #[Route('', name: 'sof_exec_dep_prod_lancer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function lancer(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            $user = $this->getUser();

            return new JsonResponse(
                $this->productionService->lancerProduction(
                    $this->periodeId($request),
                    $plage,
                    $user instanceof Utilisateur ? $user : null,
                ),
                Response::HTTP_ACCEPTED,
            );
        });
    }

    #[Route('/historique', name: 'sof_exec_dep_prod_historique', methods: ['GET'])]
    public function historique(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $exercice = (int) ($request->query->get('exercice') ?? 0);
            if ($exercice < 2000) {
                $exercice = (int) date('Y');
            }

            return new JsonResponse([
                'productions' => $this->productionService->lister($exercice),
            ]);
        });
    }

    #[Route('/{id}', name: 'sof_exec_dep_prod_obtenir', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function obtenir(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->productionService->obtenir($id)));
    }

    #[Route('/{id}', name: 'sof_exec_dep_prod_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->productionService->supprimer($id)));
    }

    #[Route('/{id}/telecharger', name: 'sof_exec_dep_prod_dl', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function telecharger(int $id): Response
    {
        try {
            $chemin = $this->productionService->cheminTelechargement($id);
            $response = new BinaryFileResponse($chemin);
            $response->headers->set(
                'Content-Type',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            );
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($chemin));

            return $response;
        } catch (DonneesInvalidesException $e) {
            return new JsonResponse(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function periodeId(Request $request): ?int
    {
        $periode = $request->query->get('periode_id');

        return $periode !== null && $periode !== '' ? (int) $periode : null;
    }
}
