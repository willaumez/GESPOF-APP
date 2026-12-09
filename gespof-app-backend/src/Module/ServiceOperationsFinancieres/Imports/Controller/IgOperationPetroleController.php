<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgOperationPetroleService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/imports/ig/petrole/operations')]
#[IsGranted('ROLE_AGENT_SOF')]
final class IgOperationPetroleController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly IgOperationPetroleService $igOperationPetroleService,
    ) {
    }

    #[Route('', name: 'sof_ig_op_petrole_lister', methods: ['GET'])]
    public function lister(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;

        return $this->run(fn () => new JsonResponse(
            $this->igOperationPetroleService->listerFeuilles(
                $periodeId,
                $plage,
                $request->query->getBoolean('force'),
            ),
        ));
    }

    #[Route('/feuille', name: 'sof_ig_op_petrole_feuille', methods: ['GET'])]
    public function feuille(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        $compte = $request->query->getString('compte');
        $nature = $request->query->get('nature');
        $natureStr = $nature !== null && $nature !== '' ? (string) $nature : null;
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 100));

        return $this->run(fn () => new JsonResponse(
            $this->igOperationPetroleService->obtenirFeuille(
                $compte,
                $natureStr,
                $periodeId,
                $page,
                $pageSize,
                $plage,
                $request->query->getBoolean('force'),
            ),
        ));
    }

    #[Route('/importer', name: 'sof_ig_op_petrole_importer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function importer(Request $request): JsonResponse
    {
        unset($request);

        return $this->run(fn () => new JsonResponse(
            ['message' => 'Lots Oracle désactivés — utilisez GET /api/v1/sof/oracle-live/{preset}.'],
            Response::HTTP_GONE,
        ));
    }
}
