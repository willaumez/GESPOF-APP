<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Controller;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\AnnulateurChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\SuiviChargementsLecteur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Outil de développement : ces routes n'existent qu'en environnement « dev ». Hors de /api/v1/sof/,
 * pour que son interrogation régulière ne compte pas comme une consultation de la plage
 * (PlageConsulteeListener) et n'entretienne pas le préchargement.
 */
final class SuiviChargementsController extends AbstractController
{
    public function __construct(
        private readonly SuiviChargementsLecteur $lecteur,
        private readonly AnnulateurChargements $annulateur,
    ) {
    }

    #[Route('/api/v1/dev/sof/chargements', name: 'sof_dev_chargements', methods: ['GET'], env: 'dev')]
    #[IsGranted('ROLE_AGENT_SOF')]
    public function lire(): JsonResponse
    {
        return new JsonResponse($this->lecteur->lire());
    }

    /** Vide la liste des chargements terminés ou abandonnés. Aucune donnée n'est supprimée. */
    #[Route('/api/v1/dev/sof/chargements/historique/vider', name: 'sof_dev_chargements_vider', methods: ['POST'], env: 'dev')]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function vider(): JsonResponse
    {
        $this->annulateur->viderHistorique();

        return $this->lire();
    }

    /** Annule les chargements en attente et en cours, puis vide la liste. */
    #[Route('/api/v1/dev/sof/chargements/annuler', name: 'sof_dev_chargements_annuler', methods: ['POST'], env: 'dev')]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function annuler(): JsonResponse
    {
        $this->annulateur->toutAnnuler();

        return $this->lire();
    }
}
