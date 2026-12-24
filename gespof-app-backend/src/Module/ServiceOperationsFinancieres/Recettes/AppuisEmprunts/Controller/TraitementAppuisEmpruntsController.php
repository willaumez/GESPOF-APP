<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Service\TraitementAppuisEmpruntsService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Appuis, avances et emprunts (lignes SROT 83 à 89) : sources du mois, opérations saisies, report
 * SROT, contrôles et clôture. La date de fin de la topbar donne l'exercice et le mois. Consultation pour
 * les agents SOF ; saisie, confirmation, calcul et clôture pour le chef SOF.
 */
#[Route('/api/v1/sof/recettes/appuis-emprunts/traitement')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementAppuisEmpruntsController extends AbstractController
{
    public function __construct(
        private readonly TraitementAppuisEmpruntsService $service,
    ) {
    }

    #[Route('', name: 'sof_appuis_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/operations', name: 'sof_appuis_traitement_operations', methods: ['GET'])]
    public function operations(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->operations($plage, $request->query->all()));
    }

    #[Route('/etat-srot', name: 'sof_appuis_traitement_etat_srot', methods: ['GET'])]
    public function etatSrot(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->etatSrot($plage));
    }

    /** Composition d'une cellule : ?ligne=…&mois=…. */
    #[Route('/etat-srot/detail', name: 'sof_appuis_traitement_etat_srot_detail', methods: ['GET'])]
    public function detail(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->detail($plage, $request->query->all()));
    }

    #[Route('/controles', name: 'sof_appuis_traitement_controles', methods: ['GET'])]
    public function controles(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->controles($plage));
    }

    #[Route('/calculer', name: 'sof_appuis_traitement_calculer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function calculer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->calculer($plage));
    }

    #[Route('/cloturer', name: 'sof_appuis_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    #[Route('/operations', name: 'sof_appuis_traitement_operation_ajouter', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ajouterOperation(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->ajouterOperation($plage, $this->corps($request)), Response::HTTP_CREATED);
    }

    #[Route('/operations/{id}', name: 'sof_appuis_traitement_operation_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierOperation(#[PlageActive] PlageDates $plage, int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->modifierOperation($plage, $id, $this->corps($request)));
    }

    #[Route('/operations/{id}', name: 'sof_appuis_traitement_operation_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerOperation(#[PlageActive] PlageDates $plage, int $id): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->supprimerOperation($plage, $id));
    }

    /** « Néant confirmé » : { ligne, mois? } (mois de la topbar par défaut). */
    #[Route('/confirmations', name: 'sof_appuis_traitement_confirmer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function confirmer(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->confirmer($plage, $this->corps($request)), Response::HTTP_CREATED);
    }

    #[Route('/confirmations/{id}', name: 'sof_appuis_traitement_confirmation_annuler', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function annulerConfirmation(#[PlageActive] PlageDates $plage, int $id): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->annulerConfirmation($plage, $id));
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
