<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Controller;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service\ImpotsSaisieService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recettes › Impôts (saisie millions → MANUEL) — lot 7 / E-04.
 */
#[Route('/api/v1/sof/recettes/impots')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ImpotsSaisieController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ImpotsSaisieService $impotsSaisieService,
    ) {
    }

    #[Route('/{exerciceAnnee}', name: 'sof_recettes_impots_obtenir', methods: ['GET'], requirements: [
        'exerciceAnnee' => '\d{4}',
    ])]
    public function obtenir(int $exerciceAnnee): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->impotsSaisieService->obtenir($exerciceAnnee),
        ));
    }

    #[Route('/{exerciceAnnee}', name: 'sof_recettes_impots_enregistrer', methods: ['PUT'], requirements: [
        'exerciceAnnee' => '\d{4}',
    ])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrer(int $exerciceAnnee, Request $request): JsonResponse
    {
        return $this->run(function () use ($exerciceAnnee, $request) {
            $payload = json_decode($request->getContent(), true);
            $payload = \is_array($payload) ? $payload : [];
            $lignes = $payload['lignes'] ?? null;
            if (!\is_array($lignes)) {
                throw new DonneesInvalidesException('Le tableau « lignes » est obligatoire.');
            }

            return new JsonResponse(
                $this->impotsSaisieService->enregistrer($exerciceAnnee, $lignes),
            );
        });
    }
}
