<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Douanes;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recettes douanières :
 *  - Traitement du mois (/traitement) : une exécution par période (plage de la topbar), de
 *    l'extraction Oracle au report SROT ; « Extraire » passe par un traitement différé ;
 *  - Rapprochement SRD/DRHP (/rapprochement) : DOMF du traitement du mois, DRHP saisi.
 */
#[Route('/api/v1/sof/recettes/douanieres')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementDouaneController extends AbstractController
{
    public function __construct(
        private readonly TraitementDouaneService $service,
        private readonly RapprochementService $rapprochementService,
    ) {
    }

    #[Route('/traitement', name: 'sof_dou_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/traitement/operations', name: 'sof_dou_traitement_operations', methods: ['GET'])]
    public function operations(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->operations($plage, $request->query->all()));
    }

    #[Route('/traitement/rd-model', name: 'sof_dou_traitement_rd_model', methods: ['GET'])]
    public function rdModel(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->rdModel($plage));
    }

    #[Route('/traitement/extraire', name: 'sof_dou_traitement_extraire', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function extraire(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->extraire($plage));
    }

    #[Route('/traitement/cloturer', name: 'sof_dou_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    #[Route('/traitement/decisions', name: 'sof_dou_traitement_decisions', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decisions(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        $donnees = json_decode($request->getContent(), true);

        return $this->repondre(fn (): array => $this->service->decider($plage, is_array($donnees) ? $donnees : []));
    }

    #[Route('/rapprochement', name: 'sof_pages_dou_rapprochement', methods: ['GET'])]
    public function rapprochement(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->repondre(fn (): array => $this->rapprochementService->listerDouane($this->periodeId($request->query->get('periode_id')), $plage));
    }

    #[Route('/rapprochement/ligne', name: 'sof_pages_dou_rapprochement_ligne', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerRapprochementLigne(Request $request): JsonResponse
    {
        $donnees = $this->corps($request);
        $periode = $donnees['periode_id'] ?? null;
        if (!is_numeric($periode)) {
            return new JsonResponse(['message' => 'periode_id requis.'], JsonResponse::HTTP_BAD_REQUEST);
        }

        return $this->repondre(fn (): array => [
            'ligne' => $this->rapprochementService->enregistrerLigne(DomaineRapprochement::DOUANE, (int) $periode, $donnees),
        ]);
    }

    #[Route('/rapprochement/valider', name: 'sof_pages_dou_rapprochement_valider', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function validerRapprochement(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        $periode = $this->corps($request)['periode_id'] ?? null;

        return $this->repondre(fn (): array => $this->rapprochementService->valider(
            DomaineRapprochement::DOUANE,
            is_numeric($periode) ? (int) $periode : null,
            $plage,
        ));
    }

    private function periodeId(mixed $valeur): ?int
    {
        return $valeur !== null && $valeur !== '' ? (int) $valeur : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function corps(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return is_array($donnees) ? $donnees : [];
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
