<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PlageActive;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Execution\Service\RapProductionService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/execution/rap/productions')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RapProductionController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RapProductionService $rapProductionService,
    ) {
    }

    #[Route('/etape1', name: 'sof_rap_prod_etape1', methods: ['GET'])]
    public function etape1(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            [$exercice, $debut, $fin] = $this->plageDepuis($request, $plage);

            return new JsonResponse($this->rapProductionService->etape1($exercice, $debut, $fin));
        });
    }

    #[Route('/brut', name: 'sof_rap_prod_brut', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function lancerBrut(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            [$exercice, $debut, $fin] = $this->plageDepuis($request, $plage);
            $user = $this->getUser();

            return new JsonResponse(
                $this->rapProductionService->lancerBrut(
                    $exercice,
                    $debut,
                    $fin,
                    $user instanceof Utilisateur ? $user : null,
                ),
                Response::HTTP_ACCEPTED,
            );
        });
    }

    #[Route('/historique', name: 'sof_rap_prod_historique', methods: ['GET'])]
    public function historique(Request $request, #[PlageActive] ?PlageDates $plage = null): JsonResponse
    {
        return $this->run(function () use ($request, $plage) {
            $exercice = (int) ($request->query->get('exercice') ?? 0);
            if ($exercice < 2000) {
                [$exercice] = $this->plageDepuis($request, $plage);
            }

            return new JsonResponse([
                'productions' => $this->rapProductionService->historique($exercice),
            ]);
        });
    }

    #[Route('/{id}', name: 'sof_rap_prod_obtenir', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function obtenir(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->rapProductionService->obtenir($id)));
    }

    #[Route('/{id}/mise-en-page', name: 'sof_rap_prod_mep', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function miseEnPage(int $id, Request $request): JsonResponse
    {
        return $this->run(function () use ($id, $request) {
            $opts = $this->payload($request);

            return new JsonResponse($this->rapProductionService->apercuMiseEnPage(
                $id,
                $opts !== [] ? $opts : null,
            ));
        });
    }

    #[Route('/{id}/final', name: 'sof_rap_prod_final', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function lancerFinal(int $id, Request $request): JsonResponse
    {
        return $this->run(function () use ($id, $request) {
            $user = $this->getUser();

            return new JsonResponse(
                $this->rapProductionService->lancerFinal(
                    $id,
                    $this->payload($request) ?: null,
                    $user instanceof Utilisateur ? $user : null,
                ),
                Response::HTTP_ACCEPTED,
            );
        });
    }

    #[Route('/{id}', name: 'sof_rap_prod_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(int $id): JsonResponse
    {
        return $this->run(function () use ($id) {
            return new JsonResponse($this->rapProductionService->supprimer($id));
        });
    }

    #[Route('/{id}/telecharger', name: 'sof_rap_prod_dl', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function telecharger(int $id): Response
    {
        try {
            $chemin = $this->rapProductionService->cheminTelechargement($id);
            $response = new BinaryFileResponse($chemin);
            $response->setContentDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                basename($chemin),
            );

            return $response;
        } catch (DonneesInvalidesException $e) {
            return new JsonResponse(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/{id}/apercu', name: 'sof_rap_prod_apercu', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function apercu(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->rapProductionService->apercuClasseur($id),
        ));
    }

    /**
     * @return array{0: int, 1: \DateTimeImmutable, 2: \DateTimeImmutable}
     */
    private function plageDepuis(Request $request, ?PlageDates $plage): array
    {
        if ($plage instanceof PlageDates && $plage->periode !== null) {
            return [
                $plage->periode->getExercice()->getAnnee(),
                $plage->debut,
                $plage->fin,
            ];
        }

        $exercice = (int) $request->query->get('exercice', date('Y'));
        $debutS = (string) $request->query->get('date_debut', sprintf('%d-01-01', $exercice));
        $finS = (string) $request->query->get('date_fin', sprintf('%d-12-31', $exercice));
        $debut = \DateTimeImmutable::createFromFormat('Y-m-d', $debutS);
        $fin = \DateTimeImmutable::createFromFormat('Y-m-d', $finS);
        if (!$debut || !$fin) {
            throw new DonneesInvalidesException('Plage de dates invalide.');
        }

        return [$exercice, $debut, $fin];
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
