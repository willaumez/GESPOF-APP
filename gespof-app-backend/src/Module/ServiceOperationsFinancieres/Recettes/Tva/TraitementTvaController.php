<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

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
 * Remboursements de TVA : une exécution par exercice, de l'extraction Oracle au report SROT. La date
 * de fin de la topbar donne l'exercice et la date jusqu'où lire ; « Extraire » passe par un traitement
 * différé. Consultation pour les agents SOF, écritures pour le chef SOF.
 */
#[Route('/api/v1/sof/recettes/tva/traitement')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementTvaController extends AbstractController
{
    public function __construct(
        private readonly TraitementTvaService $service,
    ) {
    }

    #[Route('', name: 'sof_tva_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/mandats', name: 'sof_tva_traitement_mandats', methods: ['GET'])]
    public function mandats(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->mandats($plage, $request->query->all()));
    }

    #[Route('/reglements-sans-mandat', name: 'sof_tva_traitement_reglements', methods: ['GET'])]
    public function reglementsSansMandat(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->reglementsSansMandat($plage, $request->query->all()));
    }

    #[Route('/restes-a-payer', name: 'sof_tva_traitement_restes', methods: ['GET'])]
    public function restesAPayer(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->restesAPayer($plage, $request->query->all()));
    }

    #[Route('/etat-srot', name: 'sof_tva_traitement_etat_srot', methods: ['GET'])]
    public function etatSrot(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->etatSrot($plage));
    }

    #[Route('/tofe', name: 'sof_tva_traitement_tofe', methods: ['GET'])]
    public function tofe(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->tofe($plage));
    }

    #[Route('/extraire', name: 'sof_tva_traitement_extraire', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function extraire(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->extraire($plage));
    }

    #[Route('/cloturer', name: 'sof_tva_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    #[Route('/decisions', name: 'sof_tva_traitement_decisions', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decisions(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        $corps = json_decode($request->getContent(), true);

        return $this->repondre(fn (): array => $this->service->decider($plage, is_array($corps) ? $corps : []));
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
