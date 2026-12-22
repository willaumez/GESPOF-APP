<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielPetroleService;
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
 * Configuration › Référentiels › Recettes pétrolières : types de recettes, comptes,
 * sociétés et sociétés par type. Lecture pour les agents SOF, écriture pour le chef SOF.
 */
#[Route('/api/v1/sof/referentiel/petrole')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielPetroleController extends AbstractController
{
    private const RESSOURCES = 'types|comptes|societes|societes-types';

    public function __construct(
        private readonly ReferentielPetroleService $service,
    ) {
    }

    #[Route('/options', name: 'sof_ref_petrole_options', methods: ['GET'])]
    public function options(): JsonResponse
    {
        return new JsonResponse($this->service->options());
    }

    #[Route('/{ressource}', name: 'sof_ref_petrole_lister', methods: ['GET'], requirements: ['ressource' => self::RESSOURCES])]
    public function lister(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->lister($ressource, $request->query->all())));
    }

    #[Route(
        '/{ressource}/export',
        name: 'sof_ref_petrole_exporter',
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

    #[Route('/{ressource}/{cle}', name: 'sof_ref_petrole_detail', methods: ['GET'], requirements: ['ressource' => self::RESSOURCES])]
    public function detail(string $ressource, string $cle): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse($this->service->detail($ressource, rawurldecode($cle))));
    }

    #[Route('/{ressource}', name: 'sof_ref_petrole_creer', methods: ['POST'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creer(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->creer($ressource, $this->corps($request)),
            Response::HTTP_CREATED,
        ));
    }

    #[Route('/{ressource}/{cle}', name: 'sof_ref_petrole_modifier', methods: ['PUT'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifier(string $ressource, string $cle, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->modifier($ressource, rawurldecode($cle), $this->corps($request)),
        ));
    }

    #[Route('/{ressource}/{cle}', name: 'sof_ref_petrole_desactiver', methods: ['DELETE'], requirements: ['ressource' => self::RESSOURCES])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function desactiver(string $ressource, string $cle, Request $request): JsonResponse
    {
        $valideAu = $request->query->get('valide_au');

        return $this->repondre(fn () => new JsonResponse(
            $this->service->desactiver($ressource, rawurldecode($cle), $valideAu !== null ? (string) $valideAu : null),
        ));
    }

    #[Route(
        '/{ressource}/{cle}/reactiver',
        name: 'sof_ref_petrole_reactiver',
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
        name: 'sof_ref_petrole_import_apercu',
        methods: ['POST'],
        requirements: ['ressource' => self::RESSOURCES],
    )]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function apercuImport(string $ressource, Request $request): JsonResponse
    {
        return $this->repondre(fn () => new JsonResponse(
            $this->service->apercuImport($ressource, $this->lignes($request)),
        ));
    }

    #[Route('/{ressource}/import', name: 'sof_ref_petrole_importer', methods: ['POST'], requirements: ['ressource' => self::RESSOURCES])]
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
