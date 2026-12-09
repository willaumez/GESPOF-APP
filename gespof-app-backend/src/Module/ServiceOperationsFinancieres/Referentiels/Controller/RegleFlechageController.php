<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ImpactFlechageLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page « Règles de fléchage » : lecture des tables de décision en base (versionnées), testeur,
 * couverture. La modification passe par les brouillons des référentiels paramétrables
 * (ReferentielParametrableController, Chef SOF).
 */
#[Route('/api/v1/sof/referentiel/regles-flechage')]
#[IsGranted('ROLE_AGENT_SOF')]
final class RegleFlechageController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RegleFlechageService $regleFlechageService,
        private readonly ImpactFlechageLecteur $impact,
    ) {
    }

    /**
     * Par onglet : chaînes, étapes, tables (colonnes, version en vigueur à la date, brouillon,
     * règles). ?date=AAAA-MM-JJ ou ?periode_id= (fin du mois), sinon aujourd'hui.
     */
    #[Route('/domaines', name: 'sof_regles_flechage_domaines', methods: ['GET'])]
    public function domaines(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->regleFlechageService->domaines(
            $this->texte($request->query->get('date')),
            $this->entier($request->query->get('periode_id')),
        )));
    }

    /**
     * Page simple, onglet « Par ligne SROT » : ?sens=D|R, ?date= ou ?periode_id=, ?brouillon=1
     * pour lire les brouillons à la place des versions en vigueur.
     */
    #[Route('/arbre', name: 'sof_regles_flechage_arbre', methods: ['GET'])]
    public function arbre(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->regleFlechageService->arbre(
            (string) $request->query->get('sens', 'D'),
            $this->texte($request->query->get('date')),
            $this->entier($request->query->get('periode_id')),
            $request->query->getBoolean('brouillon'),
        )));
    }

    /** Page simple, onglet « Par type d'opération » : mêmes paramètres que /arbre. */
    #[Route('/par-type', name: 'sof_regles_flechage_par_type', methods: ['GET'])]
    public function parType(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->regleFlechageService->parType(
            (string) $request->query->get('sens', 'D'),
            $this->texte($request->query->get('date')),
            $this->entier($request->query->get('periode_id')),
            $request->query->getBoolean('brouillon'),
        )));
    }

    /**
     * Référentiels paramétrables, onglet « En clair » : ?table=REGLEMENTS[&version=3] ; sans
     * version, celle en vigueur à ?date= / ?periode_id=, sinon le brouillon.
     */
    #[Route('/phrases', name: 'sof_regles_flechage_phrases', methods: ['GET'])]
    public function phrases(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->regleFlechageService->phrases(
            (string) $request->query->get('table', ''),
            $this->entier($request->query->get('version')),
            $this->texte($request->query->get('date')),
            $this->entier($request->query->get('periode_id')),
        )));
    }

    /**
     * Déprécié : remplacé par /domaines (gardé tel quel pour les appels existants).
     */
    #[Route('/tables-decision', name: 'sof_regles_flechage_tables', methods: ['GET'])]
    public function tablesDecision(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'tables' => $this->regleFlechageService->tablesDecision(),
        ]));
    }

    /** Corps : {domaine, entrees, date?, periode_id?}. */
    #[Route('/tester', name: 'sof_regles_flechage_tester', methods: ['POST'])]
    public function tester(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'resultat' => $this->regleFlechageService->tester($this->payload($request)),
        ]));
    }

    /** ?periode_id= : ajoute les lignes NONE de la période (règlements, avances, crédits délégués). */
    #[Route('/couverture', name: 'sof_regles_flechage_couverture', methods: ['GET'])]
    public function couverture(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'couverture' => $this->regleFlechageService->couverture(
                $this->entier($request->query->get('periode_id')),
            ),
        ]));
    }

    /** ?colonne=CATEGORIE&domaine=corresp_depense[&date=] : valeurs connues pour le testeur. */
    #[Route('/valeurs', name: 'sof_regles_flechage_valeurs', methods: ['GET'])]
    public function valeurs(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->regleFlechageService->valeurs(
            (string) $request->query->get('colonne', ''),
            (string) $request->query->get('domaine', ''),
            $this->texte($request->query->get('date')),
        )));
    }

    /**
     * ?table=REGLEMENTS (sinon toutes) : périodes non clôturées fléchées avec une version
     * antérieure à celle en vigueur ; « Recalculer » réutilise …/depenses/automatisees/{page}/recalculer.
     */
    #[Route('/impact', name: 'sof_regles_flechage_impact', methods: ['GET'])]
    public function impact(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->impact->impact($this->texte($request->query->get('table'))),
        ));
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

    private function texte(mixed $valeur): ?string
    {
        return is_string($valeur) && trim($valeur) !== '' ? trim($valeur) : null;
    }

    private function entier(mixed $valeur): ?int
    {
        return is_numeric($valeur) ? (int) $valeur : null;
    }
}
