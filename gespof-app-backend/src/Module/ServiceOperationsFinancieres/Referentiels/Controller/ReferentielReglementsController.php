<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielReglementsService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Configuration › Référentiels › Règlements sur ordonnances : règles de classement d'un règlement et
 * colonnes des doublons. Lecture et test pour les agents SOF, écriture pour le chef SOF.
 */
#[Route('/api/v1/sof/referentiel/reglements-ordonnances')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielReglementsController extends AbstractController
{
    public function __construct(
        private readonly ReferentielReglementsService $service,
    ) {
    }

    #[Route('', name: 'sof_ref_reglements', methods: ['GET'])]
    public function obtenir(): JsonResponse
    {
        return new JsonResponse($this->service->obtenir());
    }

    #[Route('/tester', name: 'sof_ref_reglements_tester', methods: ['POST'])]
    public function tester(Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->tester($this->corps($request))));
    }

    #[Route('/regles', name: 'sof_ref_reglements_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creer(Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->creer($this->corps($request)), Response::HTTP_CREATED));
    }

    #[Route('/regles/{id}', name: 'sof_ref_reglements_modifier', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifier(int $id, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->modifier($id, $this->corps($request))));
    }

    #[Route('/regles/{id}', name: 'sof_ref_reglements_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(int $id): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->supprimer($id)));
    }

    private function repondre(callable $action): JsonResponse
    {
        try {
            return $action();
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
