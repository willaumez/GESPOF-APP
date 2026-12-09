<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Controller;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineRapprochement;
use App\Module\ServiceOperationsFinancieres\Recettes\Beac\RecapBeacService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\ConsolidationPetroleService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\DetailParSocieteService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\QualificationTransfertService;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pages Recettes › Pétrolières (BEAC, qualification, consolidation, détail société).
 */
#[Route('/api/v1/sof/recettes/petrolieres')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RecettesPetrolieresPagesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RecapBeacService $recapBeacService,
        private readonly QualificationTransfertService $qualificationTransfertService,
        private readonly ConsolidationPetroleService $consolidationPetroleService,
        private readonly DetailParSocieteService $detailParSocieteService,
        private readonly RapprochementService $rapprochementService,
    ) {
    }

    #[Route('/recap-beac', name: 'sof_pages_pet_recap_beac', methods: ['GET'])]
    public function recapBeac(Request $request): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;

        return $this->run(fn () => new JsonResponse(
            $this->recapBeacService->obtenirActif($periodeId),
        ));
    }

    #[Route('/transferts', name: 'sof_pages_pet_transferts', methods: ['GET'])]
    public function transferts(Request $request): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;
        $afficherNa = filter_var($request->query->get('afficher_na', false), FILTER_VALIDATE_BOOLEAN);
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 100));

        return $this->run(fn () => new JsonResponse(
            $this->qualificationTransfertService->lister($periodeId, $afficherNa, $page, $pageSize),
        ));
    }

    #[Route('/transferts/{id}/beac', name: 'sof_pages_pet_transferts_beac', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function detailBeacTransfert(int $id): JsonResponse
    {
        set_time_limit(180);

        return $this->run(fn () => new JsonResponse(
            $this->qualificationTransfertService->detailBeac($id),
        ));
    }

    #[Route('/transferts/qualifier', name: 'sof_pages_pet_transferts_qualifier', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function qualifierTransferts(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = $this->payload($request);
            $periode = $payload['periode_id'] ?? null;
            $periodeId = is_numeric($periode) ? (int) $periode : null;
            /** @var list<array<string, mixed>> $lignes */
            $lignes = is_array($payload['lignes'] ?? null) ? $payload['lignes'] : [];

            $enregistrees = [];
            foreach ($lignes as $ligne) {
                if (!is_array($ligne)) {
                    continue;
                }
                $id = isset($ligne['ig_operation_id']) ? (int) $ligne['ig_operation_id'] : 0;
                if ($id <= 0) {
                    continue;
                }
                $enregistrees[] = $this->qualificationTransfertService->enregistrer($id, $ligne);
            }

            $consolidation = $this->consolidationPetroleService->recalculer($periodeId);

            return new JsonResponse([
                'nb_qualifiees' => count($enregistrees),
                'qualifications' => $enregistrees,
                'consolidation' => $consolidation,
                'message' => 'Qualification enregistrée · consolidation recalculée.',
            ], Response::HTTP_OK);
        });
    }

    #[Route('/transferts/{id}', name: 'sof_pages_pet_transferts_enregistrer', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerTransfert(int $id, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'qualification' => $this->qualificationTransfertService->enregistrer($id, $this->payload($request)),
        ]));
    }

    #[Route('/consolidation', name: 'sof_pages_pet_consolidation', methods: ['GET'])]
    public function consolidation(Request $request): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;

        return $this->run(fn () => new JsonResponse(
            $this->consolidationPetroleService->synthetiser($periodeId),
        ));
    }

    #[Route('/consolidation/recalculer', name: 'sof_pages_pet_consolidation_recalculer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function recalculerConsolidation(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = $this->payload($request);
            $periode = $payload['periode_id'] ?? null;

            return new JsonResponse(
                $this->consolidationPetroleService->recalculer(
                    is_numeric($periode) ? (int) $periode : null,
                ),
                Response::HTTP_OK,
            );
        });
    }

    #[Route('/societes', name: 'sof_pages_pet_detail_societes', methods: ['GET'])]
    public function detailSocietes(Request $request): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;
        $societe = $request->query->get('societe');
        $filtre = \is_string($societe) && $societe !== '' ? $societe : null;

        return $this->run(fn () => new JsonResponse(
            $this->detailParSocieteService->synthetiser($periodeId, $filtre),
        ));
    }

    #[Route('/rapprochement', name: 'sof_pages_pet_rapprochement', methods: ['GET'])]
    public function rapprochement(Request $request): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;

        return $this->run(fn () => new JsonResponse(
            $this->rapprochementService->listerPetrole($periodeId),
        ));
    }

    #[Route('/rapprochement/ligne', name: 'sof_pages_pet_rapprochement_ligne', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerRapprochementLigne(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = $this->payload($request);
            $periode = $payload['periode_id'] ?? null;
            if (!is_numeric($periode)) {
                return new JsonResponse(['message' => 'periode_id requis.'], Response::HTTP_BAD_REQUEST);
            }

            return new JsonResponse([
                'ligne' => $this->rapprochementService->enregistrerLigne(
                    DomaineRapprochement::PETROLE,
                    (int) $periode,
                    $payload,
                ),
            ]);
        });
    }

    #[Route('/rapprochement/valider', name: 'sof_pages_pet_rapprochement_valider', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function validerRapprochement(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = $this->payload($request);
            $periode = $payload['periode_id'] ?? null;

            return new JsonResponse(
                $this->rapprochementService->valider(
                    DomaineRapprochement::PETROLE,
                    is_numeric($periode) ? (int) $periode : null,
                ),
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}
