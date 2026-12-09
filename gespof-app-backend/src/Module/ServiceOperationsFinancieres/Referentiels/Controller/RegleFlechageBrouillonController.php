<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Controller;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageEditeurService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page « Règles de fléchage » simple : brouillon des règles (Chef SOF). L'éditeur guidé écrit
 * dans les tables de décision ; rien ne change dans les états avant la publication.
 * Date de référence (?date= ou ?periode_id=, ou dans le corps) : fin de la période affichée.
 */
#[Route('/api/v1/sof/referentiel/regles-flechage/brouillon')]
#[IsGranted('ROLE_CHEF_SOF')]
final class RegleFlechageBrouillonController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly RegleFlechageEditeurService $editeur,
        private readonly RegleFlechageService $regleFlechageService,
    ) {
    }

    /** Modifications du brouillon, en phrases. */
    #[Route('', name: 'sof_regles_flechage_brouillon_lire', methods: ['GET'])]
    public function lire(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse($this->editeur->lister($this->date($request, []))));
    }

    /** « Tout annuler » : abandonne les brouillons des tables de fléchage. */
    #[Route('', name: 'sof_regles_flechage_brouillon_annuler', methods: ['DELETE'])]
    public function annuler(): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(['annules' => $this->editeur->annuler($this->utilisateur())]));
    }

    /** Corps : saisie métier {type, exercice?, titre?, natures?, natures_ig?, categorie?, compte?, code, note?}. */
    #[Route('/regles', name: 'sof_regles_flechage_brouillon_regle_ajouter', methods: ['POST'])]
    public function ajouter(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): JsonResponse {
            $p = $this->payload($request);

            return new JsonResponse(
                $this->editeur->ajouter(self::saisie($p), $this->date($request, $p), $this->utilisateur()),
                Response::HTTP_CREATED,
            );
        });
    }

    /** Corps : {code?, titre? (TITRE_AB), note?}. */
    #[Route('/regles/{table}/{cle}', name: 'sof_regles_flechage_brouillon_regle_modifier', methods: ['PATCH'])]
    public function modifier(string $table, string $cle, Request $request): JsonResponse
    {
        return $this->run(function () use ($table, $cle, $request): JsonResponse {
            $p = $this->payload($request);

            return new JsonResponse($this->editeur->modifier($table, $cle, $p, $this->date($request, $p), $this->utilisateur()));
        });
    }

    /** Retire une règle ajoutée dans le brouillon. */
    #[Route('/regles/{table}/{cle}', name: 'sof_regles_flechage_brouillon_regle_retirer', methods: ['DELETE'])]
    public function retirer(string $table, string $cle, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->editeur->retirer($table, $cle, $this->date($request, []), $this->utilisateur()),
        ));
    }

    /**
     * Corps : {saisie?, modification?: {table, cle, code?, titre?}, effet?: bool}. N'écrit rien.
     * effet false : seulement la phrase et la règle avant laquelle la saisie se place.
     * Ni saisie ni changement : effet de tout le brouillon (écran « Vérifier et publier »).
     */
    #[Route('/simuler', name: 'sof_regles_flechage_brouillon_simuler', methods: ['POST'])]
    public function simuler(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): JsonResponse {
            $p = $this->payload($request);

            return new JsonResponse($this->editeur->simuler($p, $this->date($request, $p)));
        });
    }

    /** Corps : {date_effet: AAAA-MM-JJ, motif}. Toutes les tables ensemble, ou aucune. */
    #[Route('/publier', name: 'sof_regles_flechage_brouillon_publier', methods: ['POST'])]
    public function publier(Request $request): JsonResponse
    {
        return $this->run(function () use ($request): JsonResponse {
            $p = $this->payload($request);

            return new JsonResponse($this->editeur->publier(
                (string) ($p['date_effet'] ?? ''),
                (string) ($p['motif'] ?? ''),
                $this->utilisateur(),
            ));
        });
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private static function saisie(array $payload): array
    {
        return \is_array($payload['saisie'] ?? null) ? $payload['saisie'] : $payload;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function date(Request $request, array $payload): \DateTimeImmutable
    {
        $date = $payload['date'] ?? $request->query->get('date');
        $periode = $payload['periode_id'] ?? $request->query->get('periode_id');

        return $this->regleFlechageService->dateReference(
            \is_string($date) && trim($date) !== '' ? trim($date) : null,
            is_numeric($periode) ? (int) $periode : null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return \is_array($donnees) ? $donnees : [];
    }

    private function utilisateur(): ?Utilisateur
    {
        $u = $this->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }
}
