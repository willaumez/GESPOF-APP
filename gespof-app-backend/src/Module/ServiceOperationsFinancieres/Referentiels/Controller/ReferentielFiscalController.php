<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielFiscalService;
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
 * Configuration › Référentiels › Recettes fiscales : groupes de comptes, comptes, matrice
 * RF, natures, modes de règlement et paramètres de la chaîne.
 * Lecture pour les agents SOF, écriture pour le chef SOF.
 */
#[Route('/api/v1/sof/referentiel/fiscal')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielFiscalController extends AbstractController
{
    private const RESSOURCES = 'groupes|comptes|matrice|natures|modes';

    public function __construct(
        private readonly ReferentielFiscalService $service,
    ) {
    }

    #[Route('/options', name: 'sof_ref_fiscal_options', methods: ['GET'])]
    public function options(): JsonResponse
    {
        return new JsonResponse($this->service->options());
    }

    #[Route('/parametres', name: 'sof_ref_fiscal_parametres', methods: ['GET'])]
    public function parametres(): JsonResponse
    {
        return new JsonResponse($this->service->parametres());
    }

    #[Route('/parametres', name: 'sof_ref_fiscal_parametres_enregistrer', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerParametres(Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->enregistrerParametres($this->corps($request))));
    }

    /** Libellé Oracle : ?compte=1812-201, ou ?table=52&nature=81. */
    #[Route('/libelle-oracle', name: 'sof_ref_fiscal_libelle_oracle', methods: ['GET'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function libelleOracle(Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->libelleOracle($request->query->all())));
    }

    #[Route('/{ressource}', name: 'sof_ref_fiscal_lister', methods: ['GET'], requirements: ['ressource' => self::RESSOURCES])]
    public function lister(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->lister($ressource, $request->query->all())));
    }

    #[Route(
        '/{ressource}/export',
        name: 'sof_ref_fiscal_exporter',
        methods: ['GET'],
        requirements: ['ressource' => self::RESSOURCES],
        priority: 10,
    )]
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

    #[Route('/{ressource}/{cle}', name: 'sof_ref_fiscal_detail', methods: ['GET'], requirements: ['ressource' => self::RESSOURCES])]
    public function detail(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->detail($ressource, rawurldecode($cle))));
    }

    #[Route('/{ressource}', name: 'sof_ref_fiscal_creer', methods: ['POST'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creer(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->creer($ressource, $this->corps($request)),
            Response::HTTP_CREATED,
        ));
    }

    #[Route('/{ressource}/{cle}', name: 'sof_ref_fiscal_modifier', methods: ['PUT'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifier(string $ressource, string $cle, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->modifier($ressource, rawurldecode($cle), $this->corps($request)),
        ));
    }

    /** Suppression d'une ligne jamais utilisée ; sinon 409 avec le motif (désactiver à la place). */
    #[Route('/{ressource}/{cle}', name: 'sof_ref_fiscal_supprimer', methods: ['DELETE'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->supprimer($ressource, rawurldecode($cle)),
        ));
    }

    #[Route(
        '/{ressource}/{cle}/desactiver',
        name: 'sof_ref_fiscal_desactiver',
        methods: ['POST'],
        requirements: ['ressource' => self::RESSOURCES],
        priority: 10,
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function desactiver(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->desactiver($ressource, rawurldecode($cle)),
        ));
    }

    #[Route(
        '/{ressource}/{cle}/reactiver',
        name: 'sof_ref_fiscal_reactiver',
        methods: ['POST'],
        requirements: ['ressource' => self::RESSOURCES],
        priority: 10,
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function reactiver(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->reactiver($ressource, rawurldecode($cle)),
        ));
    }

    #[Route(
        '/{ressource}/import/apercu',
        name: 'sof_ref_fiscal_import_apercu',
        methods: ['POST'],
        requirements: ['ressource' => self::RESSOURCES],
        priority: 20,
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function apercuImport(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->apercuImport($ressource, $this->lignes($request)),
        ));
    }

    #[Route(
        '/{ressource}/import',
        name: 'sof_ref_fiscal_importer',
        methods: ['POST'],
        requirements: ['ressource' => self::RESSOURCES],
        priority: 20,
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function importer(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->importer($ressource, $this->lignes($request)),
        ));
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

    /**
     * Lignes lues du fichier Excel par le navigateur (en-têtes normalisés).
     *
     * @return list<array<string, mixed>>
     */
    private function lignes(Request $request): array
    {
        $lignes = $this->corps($request)['lignes'] ?? [];
        if (!is_array($lignes)) {
            return [];
        }

        return array_values(array_filter($lignes, 'is_array'));
    }
}
