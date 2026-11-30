<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Controller;

use App\Module\ServiceOperationsFinancieres\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Service\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/oracle-live')]
#[IsGranted('ROLE_AGENT_SOF')]
final class OracleLectureController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly OracleLectureDirecteService $oracleLecture,
    ) {
    }

    #[Route('/{preset}', name: 'sof_oracle_live_preset', methods: ['GET'], requirements: ['preset' => '[a-z0-9\-]+'])]
    public function lire(
        string $preset,
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        return $this->run(function () use ($preset, $request, $plage) {
            if (!$plage instanceof PlageDates) {
                throw new DonneesInvalidesException(
                    'Plage topbar requise (en-têtes X-SOF-Date-Debut / X-SOF-Date-Fin).',
                );
            }
            $page = max(1, (int) $request->query->get('page', 1));
            $pageSize = max(1, (int) $request->query->get('page_size', 50));
            $force = $request->query->getBoolean('force');

            return new JsonResponse($this->oracleLecture->lire($preset, $plage, $page, $pageSize, $force));
        });
    }
}
