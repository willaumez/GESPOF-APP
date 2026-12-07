<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PeriodeActive;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Service\CorrespondantsService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recettes › Correspondants (agrégat lot F10 recettes).
 */
#[Route('/api/v1/sof/recettes/correspondants')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RecettesCorrespondantsPagesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly CorrespondantsService $correspondantsService,
    ) {
    }

    #[Route('', name: 'sof_recettes_correspondants', methods: ['GET'])]
    public function index(#[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->correspondantsService->obtenirRecettes($periode?->getId()),
        ));
    }

    #[Route('/recalculer', name: 'sof_recettes_correspondants_recalculer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function recalculer(#[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->correspondantsService->recalculerRecettes($periode?->getId()),
        ));
    }
}
