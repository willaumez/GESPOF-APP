<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PeriodeActive;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DcReglementsOrdonnancesService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/imports/dc/reglements')]
#[IsGranted('ROLE_AGENT_SOF')]
final class DcReglementsOrdonnancesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly DcReglementsOrdonnancesService $dcReglementsOrdonnancesService,
    ) {
    }

    #[Route('', name: 'sof_dc_reglements_ordonnances_etat', methods: ['GET'])]
    public function etat(Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        $page = max(1, (int) $request->query->get('page', 1));
        $pageSize = max(1, (int) $request->query->get('page_size', 20));

        return $this->run(fn () => new JsonResponse(
            $this->dcReglementsOrdonnancesService->obtenirEtat($periode?->getId(), $page, $pageSize),
        ));
    }

    #[Route('/importer-oracle', name: 'sof_dc_reglements_ordonnances_importer_oracle', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function importerOracle(Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        set_time_limit(300);

        return $this->run(function () use ($request, $periode) {
            $payload = $this->payload($request);

            return new JsonResponse(
                $this->dcReglementsOrdonnancesService->importerOracle(
                    (string) ($payload['date_debut'] ?? ''),
                    (string) ($payload['date_fin'] ?? ''),
                    $periode?->getId(),
                ),
                Response::HTTP_CREATED,
            );
        });
    }

    #[Route('/importer-excel', name: 'sof_dc_reglements_ordonnances_importer_excel', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function importerExcel(Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        set_time_limit(300);

        return $this->run(function () use ($request, $periode) {
            $fichier = $request->files->get('fichier');
            if (!$fichier instanceof UploadedFile) {
                throw new DonneesInvalidesException('Fichier Excel requis (champ « fichier »).');
            }

            $dateDebut = $request->request->getString('date_debut');
            $dateFin = $request->request->getString('date_fin');

            return new JsonResponse(
                $this->dcReglementsOrdonnancesService->importerExcel(
                    $fichier,
                    $periode?->getId(),
                    $dateDebut !== '' ? $dateDebut : null,
                    $dateFin !== '' ? $dateFin : null,
                ),
                Response::HTTP_CREATED,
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
