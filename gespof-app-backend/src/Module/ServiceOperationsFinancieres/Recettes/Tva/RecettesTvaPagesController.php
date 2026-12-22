<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recettes › TVA : taux de change et RMP Assala, saisis pour la synthèse TOFE.
 */
#[Route('/api/v1/sof/recettes/tva')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RecettesTvaPagesController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ConversionTvaService $conversionTvaService,
    ) {
    }

    #[Route('/taux-change', name: 'sof_recettes_tva_taux_change', methods: ['GET'])]
    public function tauxChange(Request $request): JsonResponse
    {
        $annee = $request->query->get('exercice_annee');

        return $this->run(fn () => new JsonResponse(
            $this->conversionTvaService->tauxChange(
                is_numeric($annee) ? (int) $annee : null,
                $this->periodeId($request),
            ),
        ));
    }

    #[Route('/taux-change', name: 'sof_recettes_tva_taux_change_enregistrer', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerTauxChange(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = $this->payload($request);
            $annee = $payload['exercice_annee'] ?? null;
            if (!is_numeric($annee)) {
                throw new DonneesInvalidesException('exercice_annee requis.');
            }
            $taux = $payload['taux'] ?? null;
            if (!\is_array($taux)) {
                throw new DonneesInvalidesException('Liste « taux » requise ([{mois, devise, taux}]).');
            }
            /** @var list<array<string, mixed>> $liste */
            $liste = array_values(array_filter($taux, '\is_array'));

            return new JsonResponse(
                $this->conversionTvaService->enregistrerTauxChange((int) $annee, $liste),
            );
        });
    }

    #[Route('/rmp-assala', name: 'sof_recettes_tva_rmp_assala', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function enregistrerRmpAssala(Request $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $payload = $this->payload($request);
            $periode = $payload['periode_id'] ?? $request->query->get('periode_id');
            $usd = (string) ($payload['rmp_assala_usd'] ?? $payload['montant_usd'] ?? '');

            return new JsonResponse(
                $this->conversionTvaService->enregistrerRmpAssala(
                    is_numeric($periode) ? (int) $periode : null,
                    $usd,
                ),
            );
        });
    }

    private function periodeId(Request $request): ?int
    {
        $periode = $request->query->get('periode_id');

        return $periode !== null && $periode !== '' ? (int) $periode : null;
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
