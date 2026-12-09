<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Http\Attribute\PeriodeActive;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ImportExcelMoteur;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ModeleExcelGenerateur;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/imports')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ImportFormatController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly FormatImportRegistry $formatImportRegistry,
        private readonly ModeleExcelGenerateur $modeleExcelGenerateur,
        private readonly ImportExcelMoteur $importExcelMoteur,
    ) {
    }

    #[Route('/formats', name: 'sof_imports_formats_lister', methods: ['GET'])]
    public function listerFormats(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'formats' => $this->formatImportRegistry->listerFormats(),
            'sources' => $this->formatImportRegistry->cartographieSources(),
        ]));
    }

    #[Route('/formats/{code}/modele', name: 'sof_imports_formats_modele', methods: ['GET'])]
    public function telechargerModele(string $code): Response
    {
        return $this->run(function () use ($code) {
            $format = $this->formatImportRegistry->format($code);
            $chemin = $this->modeleExcelGenerateur->generer($format);
            $nom = 'GESPOF_modele_'.$code.'.xlsx';
            $response = new BinaryFileResponse($chemin);
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $nom);
            $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $response->deleteFileAfterSend(true);

            return $response;
        });
    }

    #[Route('/{source}/apercu', name: 'sof_imports_source_apercu', methods: ['POST'], requirements: ['source' => '(?!lots$)[a-z0-9\-]+'])]
    public function apercu(string $source, Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        set_time_limit(300);

        return $this->run(function () use ($source, $request, $periode) {
            $fichier = $request->files->get('fichier');
            if (!$fichier instanceof UploadedFile) {
                throw new DonneesInvalidesException('Fichier Excel requis (champ « fichier »).');
            }

            return new JsonResponse(
                $this->importExcelMoteur->apercu(
                    $source,
                    $fichier,
                    $periode?->getId(),
                ),
            );
        });
    }

    #[Route('/{source}/valider', name: 'sof_imports_source_valider', methods: ['POST'], requirements: ['source' => '(?!lots$)[a-z0-9\-]+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function valider(string $source, Request $request, #[PeriodeActive] ?Periode $periode = null): JsonResponse
    {
        set_time_limit(300);

        return $this->run(function () use ($source, $request, $periode) {
            $payload = $this->payload($request);
            $jeton = (string) ($payload['jeton'] ?? $request->request->getString('jeton'));
            if ($jeton === '') {
                throw new DonneesInvalidesException('Jeton d\'aperçu requis.');
            }

            $dateDebut = isset($payload['date_debut'])
                ? (string) $payload['date_debut']
                : ($request->request->getString('date_debut') ?: null);
            $dateFin = isset($payload['date_fin'])
                ? (string) $payload['date_fin']
                : ($request->request->getString('date_fin') ?: null);
            $sens = isset($payload['sens'])
                ? (string) $payload['sens']
                : ($request->request->getString('sens') ?: null);

            return new JsonResponse(
                $this->importExcelMoteur->valider(
                    $source,
                    $jeton,
                    $periode?->getId(),
                    $dateDebut,
                    $dateFin,
                    $sens,
                ),
                Response::HTTP_CREATED,
            );
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}