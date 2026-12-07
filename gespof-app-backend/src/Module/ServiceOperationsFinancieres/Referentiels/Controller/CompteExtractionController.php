<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\CodeBeacService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\CompteExtractionService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/referentiel')]
#[IsGranted('ROLE_AGENT_SOF')]
final class CompteExtractionController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly CompteExtractionService $compteExtractionService,
        private readonly CodeBeacService $codeBeacService,
    ) {
    }

    #[Route('/comptes-extraction', name: 'sof_comptes_extraction_lister', methods: ['GET'])]
    public function lister(Request $request): JsonResponse
    {
        $famille = $request->query->get('famille');
        $actifs = $request->query->get('actifs', 'oui');
        $recherche = $request->query->get('q');

        return new JsonResponse([
            'comptes' => $this->compteExtractionService->lister(
                $famille !== null ? (string) $famille : null,
                $this->parserTriState($actifs),
                $recherche !== null ? (string) $recherche : null,
            ),
        ]);
    }

    #[Route('/comptes-extraction', name: 'sof_comptes_extraction_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creer(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            ['compte' => $this->compteExtractionService->creer($this->payload($request))],
            Response::HTTP_CREATED,
        ));
    }

    #[Route('/comptes-extraction/{id}', name: 'sof_comptes_extraction_enregistrer', methods: ['PUT'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrer(int $id, Request $request): JsonResponse
    {
        $donnees = $this->payload($request);
        $confirmer = (bool) ($donnees['confirmer'] ?? $request->query->getBoolean('confirmer'));

        return $this->run(fn () => new JsonResponse([
            'compte' => $this->compteExtractionService->enregistrer($id, $donnees, $confirmer),
        ]));
    }

    #[Route('/comptes-extraction/{id}', name: 'sof_comptes_extraction_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimer(int $id): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->compteExtractionService->supprimer($id),
        ));
    }

    #[Route('/comptes-extraction/export', name: 'sof_comptes_extraction_export', methods: ['GET'])]
    public function exporter(Request $request): Response
    {
        $famille = $request->query->get('famille');
        $csv = $this->compteExtractionService->exporterCsv($famille !== null ? (string) $famille : null);
        $response = new Response($csv);
        $disposition = HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            'comptes-extraction.csv',
        );
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', $disposition);

        return $response;
    }

    #[Route('/comptes-extraction/import/apercu', name: 'sof_comptes_extraction_import_apercu', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function apercuImport(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->compteExtractionService->apercuImportCsv($this->lireFichierCsv($request)),
        ));
    }

    #[Route('/comptes-extraction/import', name: 'sof_comptes_extraction_import', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function importer(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->compteExtractionService->validerImportCsv($this->lireFichierCsv($request)),
        ));
    }

    #[Route('/codes-beac', name: 'sof_codes_beac_lister', methods: ['GET'])]
    public function listerCodesBeac(): JsonResponse
    {
        return new JsonResponse(['codes' => $this->codeBeacService->lister()]);
    }

    #[Route('/codes-beac', name: 'sof_codes_beac_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creerCodeBeac(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            ['code' => $this->codeBeacService->creer($this->payload($request))],
            Response::HTTP_CREATED,
        ));
    }

    #[Route('/codes-beac/{code}', name: 'sof_codes_beac_enregistrer', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerCodeBeac(string $code, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'code' => $this->codeBeacService->enregistrer(rawurldecode($code), $this->payload($request)),
        ]));
    }

    #[Route('/codes-beac/{code}', name: 'sof_codes_beac_supprimer', methods: ['DELETE'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerCodeBeac(string $code): JsonResponse
    {
        return $this->run(function () use ($code) {
            $this->codeBeacService->supprimer(rawurldecode($code));

            return new JsonResponse(null, Response::HTTP_NO_CONTENT);
        });
    }

    private function lireFichierCsv(Request $request): string
    {
        $fichier = $request->files->get('fichier') ?? $request->files->get('file');
        if ($fichier === null) {
            $brut = $request->getContent();
            if ($brut !== '') {
                return $brut;
            }
            throw new DonneesInvalidesException('Fichier CSV manquant.');
        }
        $contenu = file_get_contents((string) $fichier->getPathname());
        if ($contenu === false) {
            throw new DonneesInvalidesException('Lecture du fichier impossible.');
        }

        return $contenu;
    }

    private function parserTriState(mixed $valeur): ?bool
    {
        $s = strtolower(trim((string) $valeur));
        if ($s === '' || $s === 'tous' || $s === 'all') {
            return null;
        }
        if (in_array($s, ['1', 'true', 'oui', 'yes', 'actifs'], true)) {
            return true;
        }
        if (in_array($s, ['0', 'false', 'non', 'inactifs'], true)) {
            return false;
        }

        return true;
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