<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Parametrage\Controller;

use App\Module\ServiceOperationsFinancieres\Parametrage\Service\RapParametreService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/parametrage/rap-parametres')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RapParametreController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RapParametreService $rapParametreService,
    ) {
    }

    #[Route('/{exerciceAnnee}', name: 'sof_rap_parametres_lister', methods: ['GET'], requirements: ['exerciceAnnee' => '\d{4}'])]
    public function lister(int $exerciceAnnee): JsonResponse
    {
        return new JsonResponse($this->rapParametreService->lister($exerciceAnnee));
    }

    #[Route('/{exerciceAnnee}', name: 'sof_rap_parametres_enregistrer', methods: ['PUT'], requirements: ['exerciceAnnee' => '\d{4}'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrer(int $exerciceAnnee, Request $request): JsonResponse
    {
        return $this->run(function () use ($exerciceAnnee, $request) {
            $payload = $this->payload($request);
            $valeurs = is_array($payload['valeurs'] ?? null) ? $payload['valeurs'] : $payload;
            $user = $this->getUser();

            return new JsonResponse($this->rapParametreService->enregistrer(
                $exerciceAnnee,
                $valeurs,
                $user instanceof Utilisateur ? $user : null,
            ));
        });
    }

    #[Route('/{exerciceAnnee}/{cle}/retablir', name: 'sof_rap_parametres_retablir', methods: ['POST'], requirements: ['exerciceAnnee' => '\d{4}', 'cle' => 'P\d{1,2}'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function retablir(int $exerciceAnnee, string $cle): JsonResponse
    {
        return $this->run(function () use ($exerciceAnnee, $cle) {
            $user = $this->getUser();

            return new JsonResponse($this->rapParametreService->retablir(
                $exerciceAnnee,
                $cle,
                $user instanceof Utilisateur ? $user : null,
            ));
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return is_array($donnees) ? $donnees : [];
    }
}
