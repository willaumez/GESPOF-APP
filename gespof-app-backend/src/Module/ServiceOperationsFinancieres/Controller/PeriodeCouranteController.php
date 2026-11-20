<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Controller;

use App\Module\ServiceOperationsFinancieres\Service\PeriodeService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/periode-courante')]
#[IsGranted('ROLE_AGENT_SOF')]
final class PeriodeCouranteController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly PeriodeService $periodeService,
    ) {
    }

    #[Route('', name: 'sof_periode_courante', methods: ['GET'])]
    public function obtenir(Request $request): JsonResponse
    {
        $periode = $request->query->get('periode_id');
        $periodeId = $periode !== null && $periode !== '' ? (int) $periode : null;

        return $this->run(fn () => new JsonResponse(
            $this->periodeService->periodeCourante($periodeId),
        ));
    }
}
