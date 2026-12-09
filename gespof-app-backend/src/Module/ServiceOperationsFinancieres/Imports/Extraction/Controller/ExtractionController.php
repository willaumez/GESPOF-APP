<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\ExtractionOrchestrateurService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\ExtractionSyncService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/extractions')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ExtractionController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ExtractionOrchestrateurService $orchestrateur,
        private readonly ExtractionSyncService $syncService,
    ) {
    }

    #[Route('/sync', name: 'sof_extractions_sync', methods: ['POST'])]
    public function sync(Request $request, #[PlageActive] PlageDates $plage): JsonResponse
    {
        unset($request, $plage);

        return new JsonResponse(
            ['message' => ExtractionSyncService::MESSAGE_SYNC_DESACTIVEE],
            Response::HTTP_GONE,
        );
    }

    #[Route('/consulter', name: 'sof_extractions_consulter', methods: ['POST'])]
    public function consulter(Request $request, #[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            $codes = $this->codesDepuisPayload($this->payload($request));
            $user = $this->getUser();
            $userId = $user instanceof Utilisateur ? $user->getId() : null;

            return new JsonResponse($this->syncService->consulter($plage, $codes, $userId));
        });
    }

    #[Route('/assurer', name: 'sof_extractions_assurer', methods: ['POST'])]
    public function assurer(Request $request, #[PlageActive] PlageDates $plage): JsonResponse
    {
        unset($request, $plage);

        return new JsonResponse(
            ['message' => ExtractionSyncService::MESSAGE_SYNC_DESACTIVEE],
            Response::HTTP_GONE,
        );
    }

    #[Route('/definitions', name: 'sof_extractions_definitions', methods: ['GET'])]
    public function definitions(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->orchestrateur->definitions()));
    }

    #[Route('/statuts', name: 'sof_extractions_statuts', methods: ['GET'])]
    public function statuts(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $periode = $request->query->get('periode');
            if ($periode === null || $periode === '') {
                $periode = $request->query->get('periode_id');
            }
            $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;
            $dateSituation = $request->query->get('date_situation');
            $dateSituation = is_string($dateSituation) && $dateSituation !== '' ? $dateSituation : null;

            return new JsonResponse($this->orchestrateur->statuts($periodeId, $dateSituation));
        });
    }

    #[Route('/executer', name: 'sof_extractions_executer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function executer(Request $request): JsonResponse
    {
        unset($request);

        return new JsonResponse(
            ['message' => ExtractionSyncService::MESSAGE_SYNC_DESACTIVEE],
            Response::HTTP_GONE,
        );
    }

    #[Route('/lancements/{id}', name: 'sof_extractions_lancement', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function lancement(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->orchestrateur->lancement($id)));
    }

    #[Route('/lancements/{id}/avancer', name: 'sof_extractions_avancer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function avancer(int $id): JsonResponse
    {
        unset($id);

        return new JsonResponse(
            ['message' => ExtractionSyncService::MESSAGE_SYNC_DESACTIVEE],
            Response::HTTP_GONE,
        );
    }

    #[Route('/lancements/{id}/annuler', name: 'sof_extractions_annuler', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function annuler(int $id): JsonResponse
    {
        unset($id);

        return new JsonResponse(
            ['message' => ExtractionSyncService::MESSAGE_SYNC_DESACTIVEE],
            Response::HTTP_GONE,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private function codesDepuisPayload(array $payload): array
    {
        $codes = $payload['presets'] ?? $payload['codes'] ?? [];
        if (!\is_array($codes) || $codes === []) {
            throw new DonneesInvalidesException('Au moins un preset est requis.');
        }

        $out = [];
        foreach ($codes as $c) {
            if (\is_string($c) && $c !== '') {
                $out[] = $c;
            }
        }
        if ($out === []) {
            throw new DonneesInvalidesException('Au moins un preset est requis.');
        }

        return $out;
    }
}
