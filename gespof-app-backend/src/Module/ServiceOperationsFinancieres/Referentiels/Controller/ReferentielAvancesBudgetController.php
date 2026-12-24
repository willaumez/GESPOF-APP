<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielAvancesBudgetService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Configuration › Référentiels › Avances au budget : natures à 2 chiffres, grille du titre budgétaire,
 * « Tester » une nature. Lecture pour les agents SOF, écriture pour le chef SOF.
 */
#[Route('/api/v1/sof/referentiel/avances-budget')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielAvancesBudgetController extends AbstractController
{
    public function __construct(
        private readonly ReferentielAvancesBudgetService $service,
    ) {
    }

    /** ?annee=… : l'exercice dont on montre les 2 chiffres du compte. */
    #[Route('', name: 'sof_ref_avances', methods: ['GET'])]
    public function obtenir(Request $request): JsonResponse
    {
        $annee = filter_var($request->query->get('annee'), FILTER_VALIDATE_INT);

        return new JsonResponse($this->service->obtenir(is_int($annee) ? $annee : null));
    }

    /** ?exercice=EXERCICE|ANTERIEURE&nature=… */
    #[Route('/tester', name: 'sof_ref_avances_tester', methods: ['GET'])]
    public function tester(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->tester($request->query->getString('exercice'), $request->query->getString('nature')));
    }

    #[Route('/natures', name: 'sof_ref_avances_nature_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creerNature(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->creerNature($this->corps($request)), Response::HTTP_CREATED);
    }

    #[Route('/natures/{id}', name: 'sof_ref_avances_nature_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierNature(int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->modifierNature($id, $this->corps($request)));
    }

    #[Route('/natures/{id}', name: 'sof_ref_avances_nature_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerNature(int $id): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->supprimerNature($id));
    }

    #[Route('/titres/{id}', name: 'sof_ref_avances_titre_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierTitre(int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->modifierTitre($id, $this->corps($request)));
    }

    /**
     * @param callable(): array<string, mixed> $action
     */
    private function repondre(callable $action, int $statut = Response::HTTP_OK): JsonResponse
    {
        try {
            return new JsonResponse($action(), $statut);
        } catch (ApiExceptionInterface $e) {
            $corps = ['message' => $e instanceof \Throwable ? $e->getMessage() : 'Erreur.'];
            if ($e instanceof DonneesInvalidesException && $e->getErreurs() !== []) {
                $corps['erreurs'] = $e->getErreurs();
            }

            return new JsonResponse($corps, $e->getStatusCode());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function corps(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return is_array($donnees) ? $donnees : [];
    }
}
