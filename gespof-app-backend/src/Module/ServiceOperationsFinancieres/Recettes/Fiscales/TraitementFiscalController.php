<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recettes fiscales :
 *  - Traitement du mois et Feuille Impôts (/traitement) : une exécution par période (plage de la
 *    topbar), de l'extraction Oracle au report SROT ; « Extraire » passe par un traitement différé ;
 *  - Rapprochement DGI (/rapprochement) : montants de la chaîne contre le fichier DGI importé.
 * Consultation pour les agents SOF, écritures pour le chef SOF.
 */
#[Route('/api/v1/sof/recettes/fiscales')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementFiscalController extends AbstractController
{
    public function __construct(
        private readonly TraitementFiscalService $service,
        private readonly RapprochementFiscalService $rapprochement,
    ) {
    }

    #[Route('/traitement', name: 'sof_fis_traitement', methods: ['GET'])]
    public function synthese(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->synthese($plage));
    }

    #[Route('/traitement/operations', name: 'sof_fis_traitement_operations', methods: ['GET'])]
    public function operations(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->operations($plage, $request->query->all()));
    }

    #[Route('/traitement/appariements', name: 'sof_fis_traitement_appariements', methods: ['GET'])]
    public function appariements(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->appariements($plage, $request->query->all()));
    }

    #[Route('/traitement/etat-impots', name: 'sof_fis_traitement_etat_impots', methods: ['GET'])]
    public function etatImpots(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->etatImpots($plage));
    }

    #[Route('/traitement/extraire', name: 'sof_fis_traitement_extraire', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function extraire(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->extraire($plage));
    }

    #[Route('/traitement/cloturer', name: 'sof_fis_traitement_cloturer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->cloturer($plage));
    }

    #[Route('/traitement/decisions', name: 'sof_fis_traitement_decisions', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function decisions(#[PlageActive] PlageDates $plage, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->decider($plage, self::corps($request)));
    }

    #[Route('/traitement/ajustements', name: 'sof_fis_traitement_ajustements', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ajuster(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->ajuster(self::corps($request)));
    }

    #[Route('/rapprochement', name: 'sof_fis_rapprochement', methods: ['GET'])]
    public function rapprochement(#[PlageActive] PlageDates $plage): JsonResponse
    {
        return $this->repondre(fn (): array => $this->rapprochement->obtenir($plage));
    }

    #[Route('/rapprochement/ligne', name: 'sof_fis_rapprochement_ligne', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function commenter(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->rapprochement->commenter(self::corps($request)));
    }

    #[Route('/rapprochement/valider', name: 'sof_fis_rapprochement_valider', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function validerRapprochement(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->rapprochement->valider(self::corps($request)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function corps(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return is_array($donnees) ? $donnees : [];
    }

    /**
     * @param callable(): array<string, mixed> $action
     */
    private function repondre(callable $action): JsonResponse
    {
        try {
            return new JsonResponse($action());
        } catch (ApiExceptionInterface $e) {
            $corps = ['message' => $e instanceof \Throwable ? $e->getMessage() : 'Erreur.'];
            if ($e instanceof DonneesInvalidesException && $e->getErreurs() !== []) {
                $corps['erreurs'] = $e->getErreurs();
            }

            return new JsonResponse($corps, $e->getStatusCode());
        }
    }
}
