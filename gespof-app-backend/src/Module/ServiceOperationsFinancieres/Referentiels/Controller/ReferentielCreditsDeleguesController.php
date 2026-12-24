<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielCreditsDeleguesService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Configuration › Référentiels › Crédits délégués : exceptions par n° d'AD, lignes SROT par exercice,
 * titre budgétaire (lecture seule). Lecture pour les agents SOF, écriture pour le chef SOF.
 */
#[Route('/api/v1/sof/referentiel/credits-delegues')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielCreditsDeleguesController extends AbstractController
{
    public function __construct(
        private readonly ReferentielCreditsDeleguesService $service,
    ) {
    }

    /** ?annee=… : l'exercice dont on montre le préfixe AD. */
    #[Route('', name: 'sof_ref_cdel', methods: ['GET'])]
    public function obtenir(Request $request): JsonResponse
    {
        $annee = filter_var($request->query->get('annee'), FILTER_VALIDATE_INT);

        return new JsonResponse($this->service->obtenir(is_int($annee) ? $annee : null));
    }

    #[Route('/exceptions', name: 'sof_ref_cdel_exception_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creerException(Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->creerException($this->corps($request)), Response::HTTP_CREATED);
    }

    #[Route('/exceptions/{id}', name: 'sof_ref_cdel_exception_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierException(int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->modifierException($id, $this->corps($request)));
    }

    #[Route('/exceptions/{id}', name: 'sof_ref_cdel_exception_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerException(int $id): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->supprimerException($id));
    }

    #[Route('/lignes/{exercice}', name: 'sof_ref_cdel_ligne_modifier', methods: ['PUT'], requirements: ['exercice' => 'COURANT|ARRIERE'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierLigne(string $exercice, Request $request): JsonResponse
    {
        return $this->repondre(fn (): array => $this->service->modifierLigne($exercice, $this->corps($request)));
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
