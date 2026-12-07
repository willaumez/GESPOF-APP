<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgOperationDouanesService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/imports/ig/douanes')]
#[IsGranted('ROLE_AGENT_SOF')]
final class IgOperationDouanesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly IgOperationDouanesService $igOperationDouanesService,
    ) {
    }

    #[Route('', name: 'sof_ig_douanes_grille', methods: ['GET'])]
    public function grille(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;

        return $this->run(fn () => new JsonResponse(
            $this->igOperationDouanesService->listerGrille($periodeId, $plage),
        ));
    }

    #[Route('/compte', name: 'sof_ig_douanes_compte', methods: ['GET'])]
    public function compte(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        $compte = $request->query->getString('compte');
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 100));

        return $this->run(fn () => new JsonResponse(
            $this->igOperationDouanesService->obtenirCompte(
                $compte,
                $periodeId,
                $page,
                $pageSize,
                $plage,
                $request->query->getBoolean('force'),
            ),
        ));
    }

    #[Route('/importer', name: 'sof_ig_douanes_importer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function importer(Request $request): JsonResponse
    {
        unset($request);

        return $this->run(fn () => new JsonResponse(
            ['message' => 'Lots Oracle désactivés — utilisez GET /api/v1/sof/oracle-live/ig-douanes.'],
            Response::HTTP_GONE,
        ));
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
