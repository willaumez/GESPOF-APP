<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\PageActualisationService;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/pages')]
#[IsGranted('ROLE_AGENT_SOF')]
final class PageDonneesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly PageActualisationService $pageActualisationService,
    ) {
    }

    #[Route('/catalogue', name: 'sof_pages_catalogue', methods: ['GET'])]
    public function catalogue(): JsonResponse
    {
        $out = [];
        foreach (SofPageOracleCatalogue::tous() as $code => $presets) {
            $out[] = ['page_code' => $code, 'presets' => $presets];
        }

        return new JsonResponse(['pages' => $out]);
    }

    #[Route('/{pageCode}/donnees', name: 'sof_pages_donnees', methods: ['GET'], requirements: ['pageCode' => '[a-z0-9._-]+'])]
    public function donnees(string $pageCode, #[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->pageActualisationService->lireDonnees($pageCode, $plage),
        ));
    }

    #[Route('/{pageCode}/actualiser', name: 'sof_pages_actualiser', methods: ['POST'], requirements: ['pageCode' => '[a-z0-9._-]+'])]
    public function actualiser(string $pageCode, #[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        // ?relire_oracle=1 : relit Oracle au lieu de réutiliser une lecture de moins de 30 min.
        $relireOracle = $request->query->getBoolean('relire_oracle');

        return $this->run(function () use ($pageCode, $plage, $relireOracle) {
            $user = $this->getUser();
            $auteur = $user instanceof Utilisateur ? $user : null;

            return new JsonResponse(
                $this->pageActualisationService->lancer($pageCode, $plage, $auteur, $relireOracle),
                Response::HTTP_ACCEPTED,
            );
        });
    }

    #[Route('/actualisations/{id}', name: 'sof_pages_actualisation_statut', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function statut(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->pageActualisationService->statut($id),
        ));
    }

    #[Route('/actualisations/{id}/valider', name: 'sof_pages_actualisation_valider', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function valider(int $id, Request $request): JsonResponse
    {
        $force = $request->query->getBoolean('force')
            || $request->request->getBoolean('force');

        return $this->run(fn () => new JsonResponse(
            $this->pageActualisationService->valider($id, $force),
        ));
    }
}
