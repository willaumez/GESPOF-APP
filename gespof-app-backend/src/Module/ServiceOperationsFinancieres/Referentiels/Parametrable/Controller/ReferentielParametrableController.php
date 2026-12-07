<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Controller;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielStructureService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielVersionService;
use App\Shared\Controller\DomainExceptionResponseTrait;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/v1/sof/referentiels-parametrables')]
#[IsGranted('ROLE_AGENT_SOF')]
final class ReferentielParametrableController extends AbstractController
{
    use DomainExceptionResponseTrait;

    public function __construct(
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
        private readonly ReferentielLecteur $lecteur,
        private readonly ReferentielStructureService $structureService,
        private readonly ReferentielVersionService $versionService,
        private readonly FlechageParametrableService $flechageService,
    ) {
    }

    #[Route('', name: 'sof_ref_param_lister', methods: ['GET'])]
    public function lister(Request $request): JsonResponse
    {
        $date = $this->dateDepuisRequete($request);
        $natureFiltre = $request->query->get('nature');
        $nature = null;
        if (\is_string($natureFiltre) && $natureFiltre !== '') {
            $nature = NatureReferentiel::tryFrom(strtoupper($natureFiltre));
        }
        $refs = $this->referentielRepository->findBy([], ['code' => 'ASC']);
        $out = [];
        foreach ($refs as $ref) {
            if ($nature !== null && $ref->getNature() !== $nature) {
                continue;
            }
            $out[] = $this->serialiserReferentielResume($ref, $date);
        }

        return new JsonResponse(['referentiels' => $out]);
    }

    #[Route('', name: 'sof_ref_param_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creer(Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'referentiel' => $this->serialiserReferentiel(
                $this->structureService->creerReferentiel($this->payload($request), $this->utilisateur()),
            ),
        ], Response::HTTP_CREATED));
    }

    #[Route('/{code}', name: 'sof_ref_param_detail', methods: ['GET'])]
    public function detail(string $code): JsonResponse
    {
        $ref = $this->charger($code);

        return new JsonResponse(['referentiel' => $this->serialiserReferentiel($ref)]);
    }

    #[Route('/{code}/colonnes', name: 'sof_ref_param_colonne_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ajouterColonne(string $code, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'colonne' => $this->serialiserColonne(
                $this->structureService->ajouterColonne($this->charger($code), $this->payload($request), $this->utilisateur()),
            ),
        ], Response::HTTP_CREATED));
    }

    #[Route('/{code}/colonnes/{colonne}', name: 'sof_ref_param_colonne_mod', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierColonne(string $code, string $colonne, Request $request): JsonResponse
    {
        return $this->run(function () use ($code, $colonne, $request): JsonResponse {
            $col = $this->colonneRepository->findOneParCode($this->charger($code), $colonne)
                ?? throw new DonneesInvalidesException(sprintf('Colonne « %s » introuvable.', $colonne));

            return new JsonResponse([
                'colonne' => $this->serialiserColonne(
                    $this->structureService->modifierColonne($col, $this->payload($request), $this->utilisateur()),
                ),
            ]);
        });
    }

    #[Route('/{code}/colonnes/{colonne}/terminer', name: 'sof_ref_param_colonne_fin', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function terminerColonne(string $code, string $colonne, Request $request): JsonResponse
    {
        return $this->run(function () use ($code, $colonne, $request): JsonResponse {
            $col = $this->colonneRepository->findOneParCode($this->charger($code), $colonne)
                ?? throw new DonneesInvalidesException(sprintf('Colonne « %s » introuvable.', $colonne));
            $payload = $this->payload($request);
            $valideAu = new \DateTimeImmutable((string) ($payload['valide_au'] ?? 'today'));

            return new JsonResponse([
                'colonne' => $this->serialiserColonne(
                    $this->structureService->terminerColonne($col, $valideAu, $this->utilisateur()),
                ),
            ]);
        });
    }

    #[Route('/{code}/versions', name: 'sof_ref_param_versions_lister', methods: ['GET'])]
    public function listerVersions(string $code): JsonResponse
    {
        $ref = $this->charger($code);
        $versions = $this->versionRepository->listerPourReferentiel($ref);

        return new JsonResponse([
            'versions' => array_map(fn ($v) => $this->serialiserVersion($v), $versions),
        ]);
    }

    #[Route('/{code}/versions', name: 'sof_ref_param_version_creer', methods: ['POST'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function creerVersion(string $code, Request $request): JsonResponse
    {
        return $this->run(function () use ($code, $request): JsonResponse {
            $ref = $this->charger($code);
            $p = $this->payload($request);
            $depuis = null;
            if (isset($p['depuis'])) {
                $depuis = $this->versionRepository->findByReferentielAndNumero($ref, (int) $p['depuis']);
            }
            $version = $this->versionService->creerBrouillon(
                $ref,
                new \DateTimeImmutable((string) ($p['date_effet'] ?? 'today')),
                isset($p['exercice']) ? (int) $p['exercice'] : null,
                $depuis,
                $this->utilisateur(),
            );

            return new JsonResponse(['version' => $this->serialiserVersion($version)], Response::HTTP_CREATED);
        });
    }

    #[Route('/{code}/versions/{numero}', name: 'sof_ref_param_version_detail', methods: ['GET'], requirements: ['numero' => '\d+'])]
    public function versionDetail(string $code, int $numero): JsonResponse
    {
        $version = $this->chargerVersion($code, $numero);
        $lignes = $this->ligneRepository->listerPourVersion($version, false);

        return new JsonResponse([
            'version' => $this->serialiserVersion($version),
            'lignes' => array_map(fn ($l) => $this->serialiserLigne($l), $lignes),
        ]);
    }

    #[Route('/{code}/versions/{numero}/lignes', name: 'sof_ref_param_ligne_creer', methods: ['POST'], requirements: ['numero' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function ajouterLigne(string $code, int $numero, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'ligne' => $this->serialiserLigne(
                $this->versionService->enregistrerLigne($this->chargerVersion($code, $numero), $this->payload($request)),
            ),
        ], Response::HTTP_CREATED));
    }

    #[Route('/{code}/versions/{numero}/lignes/{cle}', name: 'sof_ref_param_ligne_mod', methods: ['PUT'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function modifierLigne(string $code, int $numero, string $cle, Request $request): JsonResponse
    {
        return $this->run(fn () => new JsonResponse([
            'ligne' => $this->serialiserLigne(
                $this->versionService->modifierLigne($this->chargerVersion($code, $numero), $cle, $this->payload($request)),
            ),
        ]));
    }

    #[Route('/{code}/versions/{numero}/lignes/{cle}', name: 'sof_ref_param_ligne_sup', methods: ['DELETE'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function supprimerLigne(string $code, int $numero, string $cle): JsonResponse
    {
        return $this->run(function () use ($code, $numero, $cle): JsonResponse {
            $this->versionService->retirerLigne($this->chargerVersion($code, $numero), $cle);

            return new JsonResponse(['ok' => true]);
        });
    }

    #[Route('/{code}/versions/{numero}/non-regression', name: 'sof_ref_param_nr', methods: ['POST'], requirements: ['numero' => '\d+'])]
    public function nonRegression(string $code, int $numero): JsonResponse
    {
        return $this->run(fn () => new JsonResponse(
            $this->versionService->nonRegression($this->chargerVersion($code, $numero)),
        ));
    }

    #[Route('/{code}/versions/{numero}/publier', name: 'sof_ref_param_publier', methods: ['POST'], requirements: ['numero' => '\d+'])]
    #[IsGranted('ROLE_CHEF_SOF')]
    public function publier(string $code, int $numero, Request $request): JsonResponse
    {
        return $this->run(function () use ($code, $numero, $request): JsonResponse {
            $motif = $this->payload($request)['accepter_ecarts_motif'] ?? null;
            $version = $this->versionService->publier(
                $this->chargerVersion($code, $numero),
                $this->utilisateur(),
                is_string($motif) ? $motif : null,
            );

            return new JsonResponse(['version' => $this->serialiserVersion($version)]);
        });
    }

    #[Route('/{code}/tester', name: 'sof_ref_param_tester', methods: ['POST'])]
    public function testerTable(string $code, Request $request): JsonResponse
    {
        return $this->run(function () use ($code, $request): JsonResponse {
            $p = $this->payload($request);
            $date = isset($p['date']) ? new \DateTimeImmutable((string) $p['date']) : new \DateTimeImmutable('today');
            $variante = isset($p['variante']) ? VarianteRegle::from(strtoupper((string) $p['variante'])) : null;
            $res = $this->flechageService->appliquer(
                strtoupper($code),
                (array) ($p['entrees'] ?? []),
                $date,
                $variante,
                (array) ($p['parametres'] ?? []),
            );

            return new JsonResponse([
                'sorties' => $res->sorties,
                'priorite' => $res->priorite,
                'motif' => $res->motif,
                'contexte' => $res->contexte,
                'version_id' => $res->versionId,
            ]);
        });
    }

    #[Route('/chaines/{chaine}/tester', name: 'sof_ref_param_tester_chaine', methods: ['POST'])]
    public function testerChaine(string $chaine, Request $request): JsonResponse
    {
        return $this->run(function () use ($chaine, $request): JsonResponse {
            $p = $this->payload($request);
            $date = isset($p['date']) ? new \DateTimeImmutable((string) $p['date']) : new \DateTimeImmutable('today');
            $variante = isset($p['variante']) ? VarianteRegle::from(strtoupper((string) $p['variante'])) : null;

            return new JsonResponse($this->flechageService->executerChaine(
                $chaine,
                (array) ($p['entrees'] ?? []),
                $date,
                $variante,
                (array) ($p['parametres'] ?? []),
            ));
        });
    }

    private function charger(string $code): Referentiel
    {
        return $this->referentielRepository->findOneByCode($code)
            ?? throw new DonneesInvalidesException(sprintf('Référentiel « %s » introuvable.', $code));
    }

    private function chargerVersion(string $code, int $numero): \App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion
    {
        return $this->versionRepository->findByReferentielAndNumero($this->charger($code), $numero)
            ?? throw new DonneesInvalidesException(sprintf('Version %d introuvable pour « %s ».', $numero, $code));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    private function utilisateur(): ?Utilisateur
    {
        $u = $this->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }

    private function dateDepuisRequete(Request $request): \DateTimeImmutable
    {
        $d = $request->query->get('date');

        return $d !== null ? new \DateTimeImmutable((string) $d) : new \DateTimeImmutable('today');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserReferentielResume(Referentiel $ref, \DateTimeImmutable $date): array
    {
        $enVigueur = $this->lecteur->versionEnVigueur($ref->getCode(), $date);
        $brouillon = $this->versionRepository->findBrouillon($ref);

        $nombreLignes = 0;
        if ($enVigueur !== null) {
            $nombreLignes = \count($this->ligneRepository->listerPourVersion($enVigueur, false));
        }

        return [
            'code' => $ref->getCode(),
            'libelle' => $ref->getLibelle(),
            'nature' => $ref->getNature()->value,
            'nombre_lignes' => $nombreLignes,
            'version_en_vigueur' => $enVigueur !== null ? $this->serialiserVersion($enVigueur) : null,
            'brouillon' => $brouillon !== null ? $this->serialiserVersion($brouillon) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserReferentiel(Referentiel $ref): array
    {
        $colonnes = $this->colonneRepository->listerPourReferentiel($ref);

        return [
            'code' => $ref->getCode(),
            'libelle' => $ref->getLibelle(),
            'nature' => $ref->getNature()->value,
            'colonnes_cle' => $ref->getColonnesCle(),
            'par_exercice' => $ref->isParExercice(),
            'description' => $ref->getDescription(),
            'colonnes' => array_map(fn ($c) => $this->serialiserColonne($c), $colonnes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserColonne(\App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne $c): array
    {
        return [
            'code' => $c->getCode(),
            'libelle' => $c->getLibelle(),
            'type' => $c->getType()->value,
            'role' => $c->getRole()->value,
            'obligatoire' => $c->isObligatoire(),
            'systeme' => $c->isSysteme(),
            'ordre' => $c->getOrdre(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserVersion(\App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion $v): array
    {
        return [
            'numero' => $v->getNumero(),
            'statut' => $v->getStatut()->value,
            'date_effet' => $v->getDateEffet()->format('Y-m-d'),
            'exercice_annee' => $v->getExerciceAnnee(),
            'empreinte' => $v->getEmpreinte(),
            'publie_le' => $v->getPublieLe()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserLigne(\App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne $l): array
    {
        return [
            'cle' => $l->getCle(),
            'valeurs' => $l->getValeurs(),
            'priorite' => $l->getPriorite(),
            'variante' => $l->getVariante()->value,
            'actif' => $l->isActif(),
        ];
    }
}