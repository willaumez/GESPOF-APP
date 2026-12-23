<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Service\TraitementReglementsService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Dépenses › Règlements sur ordonnances : traitement du mois à partir du lot XRGV (dc-regl), tableau
 * SROT de l'exercice et contrôles. La date de fin de la topbar donne l'exercice et le mois.
 * Consultation pour les agents SOF ; calcul, décisions et clôture pour le chef SOF.
 */
#[Route('/api/v1/sof/depenses/reglements/traitement')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementReglementsController extends AbstractController
{
    public function __construct(
        private readonly TraitementReglementsService $service,
    ) {
    }

    #[Route('', name: 'sof_reglements_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    /** Règlements du mois : ?statut=…&code=…&titre=…&q=…&page=…&par_page=…. */
    #[Route('/lignes', name: 'sof_reglements_traitement_lignes', methods: ['GET'])]
    public function lignes(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->lignes($plage, $request->query->all()));
    }

    #[Route('/srot', name: 'sof_reglements_traitement_srot', methods: ['GET'])]
    public function etatSrot(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->etatSrot($plage));
    }

    /** Règlements d'une cellule : ?mois=…&code=… ou ?mois=…&motif=…. */
    #[Route('/srot/detail', name: 'sof_reglements_traitement_detail', methods: ['GET'])]
    public function detail(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->detail($plage, $request->query->all()));
    }

    #[Route('/controles', name: 'sof_reglements_traitement_controles', methods: ['GET'])]
    public function controles(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->controles($plage));
    }

    #[Route('/calculer', name: 'sof_reglements_traitement_calculer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function calculer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->calculer($plage));
    }

    #[Route('/lignes/{id}/decision', name: 'sof_reglements_traitement_decider', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decider(#[PlageActive] PlageDates $plage, int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->decider($plage, $id, $this->corps($request)));
    }

    #[Route('/lignes/{id}/decision', name: 'sof_reglements_traitement_annuler_decision', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function annulerDecision(#[PlageActive] PlageDates $plage, int $id): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->annulerDecision($plage, $id));
    }

    #[Route('/cloturer', name: 'sof_reglements_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    /**
     * @return array<string, mixed>
     */
    private function corps(Request $request): array
    {
        $corps = json_decode($request->getContent(), true);

        return is_array($corps) ? $corps : [];
    }

    /**
     * @param callable(): array<string, mixed> $action
     */
    private function repondre(callable $action, int $statut = Response::HTTP_OK): JsonResponse
    {
        try {
            return new JsonResponse($action(), $statut);
        } catch (ApiExceptionInterface $e) {
            $corps = ['message' => $e instanceof \Throwable ? $e->getMessage() : 'Erreur.'];
            if ($e instanceof DonneesInvalidesException && $e->getErreurs() !== []) {
                $corps['erreurs'] = $e->getErreurs();
            }

            return new JsonResponse($corps, $e->getStatusCode());
        }
    }
}
