<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PeriodeActive;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesAutomatiseesService;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/depenses/automatisees')]
#[IsGranted('ROLE_AGENT_SOF')]
final class DepensesAutomatiseesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly DepensesAutomatiseesService $depensesAutomatiseesService,
    ) {
    }

    #[Route('/{page}', name: 'sof_depenses_automatisees_page', methods: ['GET'], requirements: ['page' => 'ordonnances|credits-delegues|avances|correspondants'])]
    public function index(string $page, Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->depensesAutomatiseesService->obtenir(
                $page,
                $periode?->getId(),
                (string) $request->query->get('vue', 'agregee'),
                (string) $request->query->get('affichage', 'mois'),
                [
                    'lignes' => $request->query->get('lignes'),
                    'search' => $request->query->get('search'),
                    'code' => $request->query->get('code'),
                    'titre' => $request->query->get('titre'),
                    'page' => $request->query->get('page'),
                    'page_size' => $request->query->get('page_size'),
                ],
                $request->query->getBoolean('force'),
            ),
        ));
    }

    #[Route('/{page}/recalculer', name: 'sof_depenses_automatisees_recalculer', methods: ['POST'], requirements: ['page' => 'ordonnances|credits-delegues|avances|correspondants'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function recalculer(string $page, Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        return $this->run(function () use ($page, $request, $periode) {
            $payload = $this->payload($request);

            return new JsonResponse(
                $this->depensesAutomatiseesService->recalculer(
                    $page,
                    $periode?->getId(),
                    (string) ($payload['vue'] ?? 'agregee'),
                    (string) ($payload['affichage'] ?? 'mois'),
                    [
                        'lignes' => $payload['lignes'] ?? null,
                        'search' => $payload['search'] ?? null,
                        'code' => $payload['code'] ?? null,
                        'titre' => $payload['titre'] ?? null,
                        'page' => $payload['page'] ?? null,
                        'page_size' => $payload['page_size'] ?? null,
                    ],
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
