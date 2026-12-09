<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionDepensesService;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionRapService;
use App\Module\ServiceOperationsFinancieres\Execution\Service\RapExtractionsApercuService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\ApiExceptionInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/execution')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ExecutionBudgetaireController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ExecutionRapService $executionRapService,
        private readonly ExecutionDepensesService $executionDepensesService,
        private readonly RapExtractionsApercuService $rapExtractionsApercuService,
    ) {
    }

    #[Route('/rap', name: 'sof_execution_rap', methods: ['GET'])]
    public function rap(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 50));

        return $this->run(fn () => new JsonResponse(
            $this->executionRapService->situation(
                $this->periodeId($request),
                $request->query->get('vue'),
                $page,
                $pageSize,
            ),
        ));
    }

    /** Bloc i — aperçu RAP mode BOP (33 colonnes). */
    #[Route('/rap/bop', name: 'sof_execution_rap_bop', methods: ['GET'])]
    public function rapBop(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 50));
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->rapExtractionsApercuService->apercuBop(
                $this->periodeId($request),
                $page,
                $pageSize,
                $plage,
                $force,
            ),
        ));
    }

    /** Bloc ii — aperçu crédits délégués (16 colonnes). */
    #[Route('/rap/cdel', name: 'sof_execution_rap_cdel', methods: ['GET'])]
    public function rapCdel(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 50));
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->rapExtractionsApercuService->apercuCdel(
                $this->periodeId($request),
                $page,
                $pageSize,
                $plage,
                $force,
            ),
        ));
    }

    #[Route('/rap/bop/export', name: 'sof_execution_rap_bop_export', methods: ['GET'])]
    public function rapBopExport(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): BinaryFileResponse|JsonResponse {
        try {
            $fichier = $this->rapExtractionsApercuService->exporterBopXlsx(
                $this->periodeId($request),
                $plage,
            );

            return $this->reponseXlsx($fichier['chemin'], $fichier['nom']);
        } catch (ApiExceptionInterface $e) {
            return new JsonResponse(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    #[Route('/rap/cdel/export', name: 'sof_execution_rap_cdel_export', methods: ['GET'])]
    public function rapCdelExport(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): BinaryFileResponse|JsonResponse {
        try {
            $fichier = $this->rapExtractionsApercuService->exporterCdelXlsx(
                $this->periodeId($request),
                $plage,
            );

            return $this->reponseXlsx($fichier['chemin'], $fichier['nom']);
        } catch (ApiExceptionInterface $e) {
            return new JsonResponse(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    #[Route('/rap/synthese', name: 'sof_execution_rap_synthese', methods: ['GET'])]
    public function rapSynthese(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $sit = $this->executionRapService->situation($this->periodeId($request));

            return new JsonResponse([
                'periode' => $sit['periode'],
                'synthese' => $sit['synthese'],
                'kpis' => $sit['kpis'],
            ]);
        });
    }

    /**
     * @return BinaryFileResponse
     */
    private function reponseXlsx(string $chemin, string $nom): BinaryFileResponse
    {
        $response = new BinaryFileResponse($chemin);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    #[Route('/depenses/sources', name: 'sof_execution_depenses_sources', methods: ['GET'])]
    public function depensesSources(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->sources($this->periodeId($request), $plage, $force),
        ));
    }

    #[Route('/depenses/titres', name: 'sof_execution_titres', methods: ['GET'])]
    public function titres(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->parTitres($this->periodeId($request), $plage, $force),
        ));
    }

    #[Route('/depenses/titres-natures', name: 'sof_execution_titres_natures', methods: ['GET'])]
    public function titresNatures(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->parTitresNatures($this->periodeId($request), $plage, $force),
        ));
    }

    #[Route('/depenses/missions', name: 'sof_execution_missions', methods: ['GET'])]
    public function missions(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->parMissions($this->periodeId($request), $plage, $force),
        ));
    }

    #[Route('/depenses/hors-ordonnances', name: 'sof_execution_hors_ordos', methods: ['GET'])]
    public function horsOrdos(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $force = $request->query->getBoolean('force');
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 50));

        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->horsOrdonnances(
                $this->periodeId($request),
                $plage,
                $page,
                $pageSize,
                $force,
            ),
        ));
    }

    #[Route('/depenses/controles', name: 'sof_execution_depenses_controles', methods: ['GET'])]
    public function depensesControles(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): JsonResponse {
        $force = $request->query->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->controles($this->periodeId($request), $plage, $force),
        ));
    }

    #[Route('/depenses/export', name: 'sof_execution_depenses_export', methods: ['GET'])]
    public function depensesExport(
        Request $request,
        #[PlageActive] ?PlageDates $plage = null,
    ): BinaryFileResponse|JsonResponse {
        try {
            $fichier = $this->executionDepensesService->exporterExcel(
                $this->periodeId($request),
                $plage,
                $request->query->getBoolean('force'),
            );

            return $this->reponseXlsx($fichier['chemin'], $fichier['nom']);
        } catch (ApiExceptionInterface $e) {
            return new JsonResponse(['message' => $e->getMessage()], $e->getStatusCode());
        }
    }

    #[Route('/resume', name: 'sof_execution_resume', methods: ['GET'])]
    public function resume(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->executionDepensesService->resume($this->periodeId($request)),
        ));
    }

    private function periodeId(Request $request): ?int
    {
        $periode = $request->query->get('periode_id');

        return $periode !== null && $periode !== '' ? (int) $periode : null;
    }
}
