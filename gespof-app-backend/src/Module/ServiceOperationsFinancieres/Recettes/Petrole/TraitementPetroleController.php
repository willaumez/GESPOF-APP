<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Petrole;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recettes pétrolières › Traitement du mois : une exécution par période (plage de la topbar),
 * de l'extraction Oracle au report SROT. « Extraire » passe par un traitement différé.
 */
#[Route('/api/v1/sof/recettes/petrolieres/traitement')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementPetroleController extends AbstractController
{
    public function __construct(
        private readonly TraitementPetroleService $service,
    ) {
    }

    #[Route('', name: 'sof_pet_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/operations', name: 'sof_pet_traitement_operations', methods: ['GET'])]
    public function operations(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->operations($plage, $request->query->all()));
    }

    #[Route('/rd-model', name: 'sof_pet_traitement_rd_model', methods: ['GET'])]
    public function rdModel(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->rdModel($plage));
    }

    #[Route('/extraire', name: 'sof_pet_traitement_extraire', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function extraire(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->extraire($plage));
    }

    #[Route('/cloturer', name: 'sof_pet_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    #[Route('/decisions', name: 'sof_pet_traitement_decisions', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decisions(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        $donnees = json_decode($request->getContent(), true);

        return $this->repondre(fn (): array => $this->service->decider($plage, is_array($donnees) ? $donnees : []));
    }

    /**
     * @param callable(): array<string, mixed> $action
     */
    private function repondre(callable $action): JsonResponse
    {
        try {
            return new JsonResponse($action());
        } catch (ApiExceptionInterface $e) {
            $corps = ['message' => $e instanceof \Throwable ? $e->getMessage() : 'Erreur.'];
            if ($e instanceof DonneesInvalidesException && $e->getErreurs() !== []) {
                $corps['erreurs'] = $e->getErreurs();
            }

            return new JsonResponse($corps, $e->getStatusCode());
        }
    }
}
