<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielAppuisEmpruntsService;
use App\Shared\Exception\ApiExceptionInterface;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Configuration › Référentiels › Appuis, avances et emprunts : lignes (source du montant de chaque
 * ligne SROT du bloc Emprunts) et bailleurs. Lecture pour les agents SOF, écriture pour le chef SOF.
 */
#[Route('/api/v1/sof/referentiel/appuis-emprunts')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielAppuisEmpruntsController extends AbstractController
{
    private const RESSOURCES = 'lignes|bailleurs';

    public function __construct(
        private readonly ReferentielAppuisEmpruntsService $service,
    ) {
    }

    #[Route('/options', name: 'sof_ref_appuis_options', methods: ['GET'])]
    public function options(): JsonResponse
    {
        return new JsonResponse($this->service->options());
    }

    /** Ancienne correspondance en dur comparée au référentiel (vérification de la migration). */
    #[Route('/ancienne-correspondance', name: 'sof_ref_appuis_ancienne_correspondance', methods: ['GET'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ancienneCorrespondance(): JsonResponse
    {
        return new JsonResponse($this->service->ancienneCorrespondance());
    }

    #[Route('/{ressource}', name: 'sof_ref_appuis_lister', methods: ['GET'], requirements: ['ressource' => self::RESSOURCES])]
    public function lister(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->lister($ressource, $request->query->all())));
    }

    #[Route('/{ressource}/export', name: 'sof_ref_appuis_exporter', methods: ['GET'], requirements: ['ressource' => self::RESSOURCES], priority: 10)]
    public function exporter(string $ressource, Request $request): Response
    {
        try {
            $fichier = $this->service->exporter($ressource, $request->query->all());
        } catch (ApiExceptionInterface $e) {
            return $this->erreur($e);
        }

        $reponse = new Response($fichier['contenu']);
        $reponse->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $reponse->headers->set('Content-Disposition', $reponse->headers->makeDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $fichier['nom'],
        ));

        return $reponse;
    }

    #[Route('/{ressource}', name: 'sof_ref_appuis_creer', methods: ['POST'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creer(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->creer($ressource, $this->corps($request)), Response::HTTP_CREATED));
    }

    #[Route('/{ressource}/{cle}', name: 'sof_ref_appuis_modifier', methods: ['PUT'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifier(string $ressource, string $cle, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->modifier($ressource, rawurldecode($cle), $this->corps($request))));
    }

    /** Suppression d'un élément jamais cité par la chaîne ; sinon 409 avec le motif (désactiver à la place). */
    #[Route('/{ressource}/{cle}', name: 'sof_ref_appuis_supprimer', methods: ['DELETE'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->supprimer($ressource, rawurldecode($cle))));
    }

    #[Route('/{ressource}/{cle}/desactiver', name: 'sof_ref_appuis_desactiver', methods: ['POST'], requirements: ['ressource' => self::RESSOURCES], priority: 10)]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function desactiver(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->desactiver($ressource, rawurldecode($cle))));
    }

    #[Route('/{ressource}/{cle}/reactiver', name: 'sof_ref_appuis_reactiver', methods: ['POST'], requirements: ['ressource' => self::RESSOURCES], priority: 10)]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function reactiver(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->reactiver($ressource, rawurldecode($cle))));
    }

    private function repondre(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (ApiExceptionInterface $e) {
            return $this->erreur($e);
        }
    }

    private function erreur(ApiExceptionInterface $e): JsonResponse
    {
        $corps = ['message' => $e instanceof \Throwable ? $e->getMessage() : 'Erreur.'];
        if ($e instanceof DonneesInvalidesException && $e->getErreurs() !== []) {
            $corps['erreurs'] = $e->getErreurs();
        }

        return new JsonResponse($corps, $e->getStatusCode());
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
