<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Correspondants;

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
 * Correspondants, recettes et dépenses : une exécution par exercice, de l'extraction au report SROT. La
 * date de fin de la topbar donne l'exercice et le mois jusqu'où lire ; « Extraire » passe par un
 * traitement différé. Consultation pour les agents SOF, écritures pour le chef SOF.
 */
#[Route('/api/v1/sof/recettes/correspondants/traitement')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementCorrespondantsController extends AbstractController
{
    public function __construct(
        private readonly TraitementCorrespondantsService $service,
    ) {
    }

    #[Route('', name: 'sof_corr_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/montants', name: 'sof_corr_traitement_montants', methods: ['GET'])]
    public function montants(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->montants($plage, $request->query->all()));
    }

    #[Route('/comptes-a-classer', name: 'sof_corr_traitement_a_classer', methods: ['GET'])]
    public function comptesAClasser(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->comptesAClasser($plage));
    }

    /** Règlements d'un compte : ?compte=4663-121&mois=1&sens=DEPENSE (lecture Oracle, en cache). */
    #[Route('/operations', name: 'sof_corr_traitement_operations', methods: ['GET'])]
    public function operations(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->operations($plage, $request->query->all()));
    }

    #[Route('/etat-srot', name: 'sof_corr_traitement_etat_srot', methods: ['GET'])]
    public function etatSrot(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->etatSrot($plage));
    }

    #[Route('/controle-dsi', name: 'sof_corr_traitement_controle_dsi', methods: ['GET'])]
    public function controleDsi(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->controleDsi($plage));
    }

    #[Route('/reglages', name: 'sof_corr_traitement_reglages', methods: ['GET'])]
    public function reglages(): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->reglages());
    }

    #[Route('/reglages', name: 'sof_corr_traitement_reglages_enregistrer', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerReglages(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->enregistrerReglages($this->corps($request)));
    }

    #[Route('/extraire', name: 'sof_corr_traitement_extraire', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function extraire(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->extraire($plage));
    }

    #[Route('/cloturer', name: 'sof_corr_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage, $this->corps($request)));
    }

    #[Route('/decisions', name: 'sof_corr_traitement_decisions', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decisions(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->decider($plage, $this->corps($request)));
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
