<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ExerciceClotureOuvertureService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ExerciceService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\SuppressionExerciceService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/referentiel/exercices')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ExerciceController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ExerciceService $exerciceService,
    ) {
    }

    #[Route('', name: 'sof_exercices_lister', methods: ['GET'])]
    public function lister(): JsonResponse
    {
        return new JsonResponse(['exercices' => $this->exerciceService->lister()]);
    }

    #[Route('/courant', name: 'sof_exercices_courant', methods: ['GET'])]
    public function courant(): JsonResponse
    {
        $exercice = $this->exerciceService->courant();
        if ($exercice === null) {
            return new JsonResponse(['exercice' => null], Response::HTTP_OK);
        }

        return new JsonResponse(['exercice' => $exercice]);
    }

    #[Route('/{annee}', name: 'sof_exercices_obtenir', methods: ['GET'], requirements: ['annee' => '\d{4}'])]
    public function obtenir(int $annee): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'exercice' => $this->exerciceService->obtenir($annee),
        ]));
    }

    #[Route('/{annee}', name: 'sof_exercices_enregistrer', methods: ['PUT'], requirements: ['annee' => '\d{4}'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrer(int $annee, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'exercice' => $this->exerciceService->enregistrer($annee, $this->payload($request)),
        ]));
    }

    #[Route('', name: 'sof_exercices_ouvrir', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ouvrir(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $donnees = $this->payload($request);

            // { "annee": 2024 } : crée cette année et ses 12 mois (« Définir l'exercice », barre du haut).
            if (\array_key_exists('annee', $donnees)) {
                $annee = filter_var($donnees['annee'], \FILTER_VALIDATE_INT);
                if ($annee === false) {
                    throw new DonneesInvalidesException('Le champ « annee » doit être une année (AAAA).');
                }

                return new JsonResponse(
                    ['exercice' => $this->exerciceService->creerExercice($annee)],
                    Response::HTTP_CREATED,
                );
            }

            // Ouverture officielle de N+1 (exercice N clôturé).
            $anneeSource = isset($donnees['annee_source']) ? (int) $donnees['annee_source'] : null;

            return new JsonResponse(
                ['exercice' => $this->exerciceService->ouvrirNouvelExercice($anneeSource)],
                Response::HTTP_CREATED,
            );
        });
    }

    /**
     * Supprime l'exercice, ses 12 mois et toutes leurs données (irréversible, administrateur).
     * ?apercu=1 : compte ce qui serait supprimé, sans rien supprimer.
     * ?confirmation=AAAA : supprime (l'année retapée doit correspondre).
     */
    #[Route('/{annee}', name: 'sof_exercices_supprimer', methods: ['DELETE'], requirements: ['annee' => '\d{4}'])]
    #[IsGranted('ROLE_ADMINISTRATEUR')]
    public function supprimer(int $annee, Request $request, SuppressionExerciceService $suppression): JsonResponse
    {
        return $this->run(function () use ($annee, $request, $suppression): JsonResponse {
            if ($request->query->getBoolean('apercu')) {
                return new JsonResponse($suppression->apercuExercice($annee));
            }

            return new JsonResponse($suppression->supprimerExercice($annee, $request->query->getString('confirmation')));
        });
    }

    #[Route('/{annee}/cloturer', name: 'sof_exercices_cloturer', methods: ['POST'], requirements: ['annee' => '\d{4}'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function cloturer(int $annee, Request $request): JsonResponse
    {
        return $this->run(function () use ($annee, $request) {
            $donnees = $this->payload($request);
            $provisoire = (bool) ($donnees['provisoire'] ?? false);

            return new JsonResponse([
                'exercice' => $this->exerciceService->cloturer($annee, $provisoire),
            ]);
        });
    }

    #[Route('/{annee}/rouvrir', name: 'sof_exercices_rouvrir', methods: ['POST'], requirements: ['annee' => '\d{4}'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function rouvrir(int $annee, Request $request, ExerciceClotureOuvertureService $svc): JsonResponse
    {
        return $this->run(function () use ($annee, $request, $svc) {
            $motif = (string) ($this->payload($request)['motif'] ?? '');

            return new JsonResponse($svc->rouvrir($annee, $motif));
        });
    }

    #[Route('/{annee}/assistant-ouverture', name: 'sof_exercices_assistant', methods: ['GET'], requirements: ['annee' => '\d{4}'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function assistant(int $annee, ExerciceClotureOuvertureService $svc): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($svc->etatAssistant($annee)));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);
        if (!is_array($donnees)) {
            $donnees = [];
        }

        return $donnees;
    }
}
