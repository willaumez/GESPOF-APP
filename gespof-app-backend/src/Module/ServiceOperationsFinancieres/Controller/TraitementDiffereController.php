<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Controller;

use App\Module\ServiceOperationsFinancieres\Service\TraitementDiffere\TraitementDiffereService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Exécution différée des appels SOF longs (imports et extractions Oracle) : voir
 * TraitementDiffereService. Les endpoints d'origine restent inchangés et appelables directement.
 */
#[Route('/api/v1/sof/traitements-differes')]
#[IsGranted('ROLE_AGENT_SOF')]
final class TraitementDiffereController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly TraitementDiffereService $traitementDiffereService,
    ) {
    }

    /**
     * Corps : {"methode": "GET"|"POST", "chemin": "/api/v1/sof/…?…", "corps": "<JSON>"|null}.
     * Répond 202 avec l'état du traitement ; suivre GET /{id}.
     */
    #[Route('', name: 'sof_traitements_differes_creer', methods: ['POST'])]
    public function creer(Request $request, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        return $this->run(function () use ($request, $user) {
            $data = json_decode($request->getContent(), true);
            if (!\is_array($data) || !\is_string($data['chemin'] ?? null)) {
                throw new DonneesInvalidesException('Corps attendu : {"methode", "chemin", "corps"}.');
            }
            $corps = $data['corps'] ?? null;
            if ($corps !== null && !\is_string($corps)) {
                throw new DonneesInvalidesException('« corps » doit être une chaîne JSON ou null.');
            }

            return new JsonResponse(
                $this->traitementDiffereService->creer(
                    $user,
                    (string) ($data['methode'] ?? 'GET'),
                    $data['chemin'],
                    $corps,
                    $request,
                ),
                Response::HTTP_ACCEPTED,
            );
        });
    }

    #[Route('/{id}', name: 'sof_traitements_differes_statut', methods: ['GET'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function statut(string $id, #[CurrentUser] Utilisateur $user): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->traitementDiffereService->statut($id, $user)));
    }
}
