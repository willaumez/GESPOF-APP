<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Controller;

use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/depot-excel')]
#[IsGranted('ROLE_AGENT_SOF')]
final class DepotExcelController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly DepotExcelTemporaireService $depotExcel,
    ) {
    }

    #[Route('/{preset}', name: 'sof_depot_excel_lister', methods: ['GET'], requirements: ['preset' => '[a-z0-9._-]+'])]
    public function lister(string $preset): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'preset' => $preset,
            'depots' => $this->depotExcel->lister($preset),
            'source' => 'excel_temp',
        ]));
    }

    #[Route('/{preset}/{id}', name: 'sof_depot_excel_lire', methods: ['GET'], requirements: ['preset' => '[a-z0-9._-]+', 'id' => '[a-f0-9]+'])]
    public function lire(string $preset, string $id, Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 50));

        return $this->run(fn () => new JsonResponse(
            $this->depotExcel->lire($preset, $id, $page, $pageSize),
        ));
    }

    #[Route('/{preset}', name: 'sof_depot_excel_deposer', methods: ['POST'], requirements: ['preset' => '[a-z0-9._-]+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function deposer(string $preset, Request $request): JsonResponse
    {
        return $this->run(function () use ($preset, $request) {
            $fichier = $request->files->get('fichier') ?? $request->files->get('file');
            if (!$fichier) {
                return new JsonResponse(['message' => 'Fichier requis (fichier).'], Response::HTTP_BAD_REQUEST);
            }
            $periode = $request->request->get('periode_id') ?? $request->query->get('periode_id');
            $periodeId = is_numeric($periode) ? (int) $periode : null;
            $debut = $request->request->get('date_debut') ?? $request->query->get('date_debut');
            $fin = $request->request->get('date_fin') ?? $request->query->get('date_fin');

            return new JsonResponse(
                $this->depotExcel->deposer(
                    $preset,
                    $fichier,
                    $periodeId,
                    \is_string($debut) && $debut !== '' ? $debut : null,
                    \is_string($fin) && $fin !== '' ? $fin : null,
                ),
                Response::HTTP_CREATED,
            );
        });
    }
}
