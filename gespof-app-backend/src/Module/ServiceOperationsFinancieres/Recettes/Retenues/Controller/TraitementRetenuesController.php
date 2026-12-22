<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service\TraitementRetenuesService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Retenues pension et CNAMGS : une exécution par exercice, de la lecture des fiches de comptes au
 * report SROT (lignes 410 et 420). La date de fin de la topbar donne l'exercice et le mois jusqu'où
 * lire. Consultation pour les agents SOF, écritures pour le chef SOF.
 */
#[Route('/api/v1/sof/recettes/retenues/traitement')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementRetenuesController extends AbstractController
{
    public function __construct(
        private readonly TraitementRetenuesService $service,
    ) {
    }

    #[Route('', name: 'sof_retenues_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/mouvements', name: 'sof_retenues_traitement_mouvements', methods: ['GET'])]
    public function mouvements(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->mouvements($plage, $request->query->all()));
    }

    #[Route('/etat-srot', name: 'sof_retenues_traitement_etat_srot', methods: ['GET'])]
    public function etatSrot(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->etatSrot($plage));
    }

    #[Route('/controles', name: 'sof_retenues_traitement_controles', methods: ['GET'])]
    public function controles(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->controles($plage));
    }

    #[Route('/ajustements', name: 'sof_retenues_traitement_ajustements', methods: ['GET'])]
    public function ajustements(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->ajustements($plage));
    }

    #[Route('/extraire', name: 'sof_retenues_traitement_extraire', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function extraire(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->extraire($plage));
    }

    #[Route('/cloturer', name: 'sof_retenues_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    #[Route('/decisions', name: 'sof_retenues_traitement_decisions', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decisions(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->decider($plage, $this->corps($request)));
    }

    #[Route('/ajustements', name: 'sof_retenues_traitement_ajustement_ajouter', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ajouterAjustement(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->ajouterAjustement($plage, $this->corps($request)), Response::HTTP_CREATED);
    }

    #[Route('/ajustements/{id}', name: 'sof_retenues_traitement_ajustement_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierAjustement(#[PlageActive] PlageDates $plage, int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->modifierAjustement($plage, $id, $this->corps($request)));
    }

    /** Supprime un ajustement ; pour une reprise : « lever la reprise ». */
    #[Route('/ajustements/{id}', name: 'sof_retenues_traitement_ajustement_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerAjustement(#[PlageActive] PlageDates $plage, int $id): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->supprimerAjustement($plage, $id));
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
