<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RecettePetroleService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/referentiel/recette-petrole')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RecettePetroleController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RecettePetroleService $recettePetroleService,
    ) {
    }

    #[Route('', name: 'sof_recette_petrole_page', methods: ['GET'])]
    public function page(Request $request): JsonResponse
    {
        $actifs = $request->query->get('actifs', 'oui');
        $q = $request->query->get('q');

        return new JsonResponse($this->recettePetroleService->page(
            $this->parserTriState($actifs),
            $q !== null ? (string) $q : null,
        ));
    }

    #[Route('/comptes', name: 'sof_recette_petrole_compte_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creerCompte(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            ['compte' => $this->recettePetroleService->creerCompte($this->payload($request))],
            Response::HTTP_CREATED,
        ));
    }

    #[Route('/comptes/{id}', name: 'sof_recette_petrole_compte_enregistrer', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerCompte(int $id, Request $request): JsonResponse
    {
        $donnees = $this->payload($request);
        $confirmer = (bool) ($donnees['confirmer'] ?? $request->query->getBoolean('confirmer'));

        return $this->run(fn () => new JsonResponse([
            'compte' => $this->recettePetroleService->enregistrerCompte($id, $donnees, $confirmer),
        ]));
    }

    #[Route('/comptes/{id}', name: 'sof_recette_petrole_compte_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerCompte(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->recettePetroleService->supprimerCompte($id),
        ));
    }

    #[Route('/societes', name: 'sof_recette_petrole_societe_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creerSociete(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            ['societe' => $this->recettePetroleService->creerSociete($this->payload($request))],
            Response::HTTP_CREATED,
        ));
    }

    #[Route(
        '/societes/{matricule}',
        name: 'sof_recette_petrole_societe_enregistrer',
        methods: ['PUT'],
        requirements: ['matricule' => '.+'],
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerSociete(string $matricule, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'societe' => $this->recettePetroleService->enregistrerSociete(
                rawurldecode($matricule),
                $this->payload($request),
            ),
        ]));
    }

    #[Route(
        '/societes/{matricule}',
        name: 'sof_recette_petrole_societe_supprimer',
        methods: ['DELETE'],
        requirements: ['matricule' => '.+'],
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerSociete(string $matricule): JsonResponse
    {
        return $this->run(function () use ($matricule) {
            $this->recettePetroleService->supprimerSociete(rawurldecode($matricule));

            return new JsonResponse(null, Response::HTTP_NO_CONTENT);
        });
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

    private function parserTriState(mixed $valeur): ?bool
    {
        $s = strtolower(trim((string) $valeur));
        if (in_array($s, ['oui', '1', 'true', 'actifs'], true)) {
            return true;
        }
        if (in_array($s, ['non', '0', 'false', 'inactifs'], true)) {
            return false;
        }

        return null;
    }
}
