<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RubriqueDepense;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\VarianteFlechageService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\EtapeChaine;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueDepenseRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueRecetteRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;

/**
 * Lecture des règles de fléchage pour la page « Règles de fléchage » : par onglet, les chaînes,
 * leurs étapes et leurs tables (colonnes, version en vigueur à la date, brouillon, règles).
 * Tout vient de PostgreSQL (sof_referentiel*, sof_chaine_flechage).
 */
final class RegleFlechageLecteur
{
    public function __construct(
        private readonly ReferentielLecteur $lecteur,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
        private readonly VarianteFlechageService $variantes,
        private readonly RubriqueRecetteRepository $rubriqueRecetteRepository,
        private readonly RubriqueDepenseRepository $rubriqueDepenseRepository,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function domaines(\DateTimeImmutable $date): array
    {
        /** @var array<string, array<string, mixed>> $vuesTables */
        $vuesTables = [];
        $onglets = [];
        foreach (OngletsFlechage::onglets() as $onglet) {
            $chaines = [];
            $codesTables = [];
            foreach ($onglet['chaines'] as $chaine) {
                $etapes = OngletsFlechage::etapesAvantChaine($chaine['domaine']);
                foreach ($this->lecteur->chaine($chaine['code']) as $etape) {
                    $etapes[] = $this->serialiserEtape($etape);
                }
                foreach ($etapes as $e) {
                    $codesTables[(string) $e['table']] = true;
                }
                $chaines[] = [
                    'code' => $chaine['code'],
                    'domaine' => $chaine['domaine']->value,
                    'libelle' => $chaine['libelle'],
                    'nomenclature' => OngletsFlechage::nomenclature($chaine['domaine']),
                    'etapes' => $etapes,
                ];
            }

            $tables = [];
            foreach (array_keys($codesTables) as $code) {
                $tables[] = $vuesTables[$code] ??= $this->vueTable($code, $date);
            }

            $onglets[] = [
                'onglet' => $onglet['onglet'],
                'libelle' => $onglet['libelle'],
                'domaines' => array_map(static fn (array $c): string => $c['domaine']->value, $onglet['chaines']),
                'chaines' => $chaines,
                'tables' => $tables,
            ];
        }

        return [
            'date' => $date->format('Y-m-d'),
            'variante' => $this->variantes->description($date),
            'domaines' => $onglets,
            'libelles_codes' => $this->libellesCodes(),
        ];
    }

    /**
     * Valeurs citées dans les règles en vigueur pour une colonne des tables d'un domaine.
     *
     * @return list<string>
     */
    public function valeursCitees(DomaineFlechage $domaine, string $colonne, \DateTimeImmutable $date): array
    {
        $tables = array_map(
            static fn (array $e): string => (string) $e['table'],
            OngletsFlechage::etapesAvantChaine($domaine),
        );
        $chaine = OngletsFlechage::chaine($domaine);
        foreach ($chaine !== null ? $this->lecteur->chaine($chaine) : [] as $etape) {
            $tables[] = $etape->table;
        }

        $valeurs = [];
        foreach (array_unique($tables) as $table) {
            foreach ($this->lecteur->lignes($table, $date) as $ligne) {
                $cellule = $ligne->getValeurs()[$colonne] ?? null;
                if (!is_scalar($cellule)) {
                    continue;
                }
                foreach (OngletsFlechage::valeursCitees((string) $cellule) as $v) {
                    $valeurs[$v] = true;
                }
            }
        }

        return array_keys($valeurs);
    }

    /** Libellé SROT d'un code, dans la nomenclature du domaine. */
    public function libelleCode(string $code, DomaineFlechage $domaine): ?string
    {
        if ($code === '' || $code === 'NONE') {
            return null;
        }
        $rubrique = OngletsFlechage::nomenclature($domaine) === 'recettes'
            ? $this->rubriqueRecetteRepository->findByCode($code)
            : $this->rubriqueDepenseRepository->findByCode($code);

        return $rubrique?->getLibelle();
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserEtape(EtapeChaine $etape): array
    {
        return [
            'etape' => $etape->etape,
            'table' => $etape->table,
            'entrees' => $etape->mappingEntrees,
            'condition' => $etape->condition !== null && trim($etape->condition) !== '' ? $etape->condition : null,
            'sortie' => $etape->sortie,
            'avant_chaine' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function vueTable(string $code, \DateTimeImmutable $date): array
    {
        $ref = $this->lecteur->referentiel($code);
        $version = $this->lecteur->versionEnVigueur($code, $date);
        $brouillon = $this->versionRepository->findBrouillon($ref);

        $lignes = $version instanceof ReferentielVersion
            ? $this->ligneRepository->listerPourVersion($version, false)
            : [];
        usort(
            $lignes,
            static fn (ReferentielLigne $a, ReferentielLigne $b): int => ($a->getPriorite() ?? 0) <=> ($b->getPriorite() ?? 0),
        );

        return [
            'code' => $ref->getCode(),
            'libelle' => $ref->getLibelle(),
            'source_origine' => $ref->getSourceOrigine(),
            'description' => $ref->getDescription(),
            'colonnes' => array_map(
                static fn (ReferentielColonne $c): array => [
                    'code' => $c->getCode(),
                    'libelle' => $c->getLibelle(),
                    'role' => $c->getRole()->value,
                    'type' => $c->getType()->value,
                    'expression' => $c->getExpression(),
                    'ordre' => $c->getOrdre(),
                ],
                $this->colonneRepository->listerPourReferentiel($ref, $date),
            ),
            'version_en_vigueur' => $version instanceof ReferentielVersion ? [
                'numero' => $version->getNumero(),
                'date_effet' => $version->getDateEffet()->format('Y-m-d'),
                'publie_le' => $version->getPublieLe()?->format(\DateTimeInterface::ATOM),
                'auteur' => $version->getAuteur() !== null
                    ? trim($version->getAuteur()->getPrenom().' '.$version->getAuteur()->getNom())
                    : null,
                'motif' => $version->getMotif(),
                'empreinte' => $version->getEmpreinte(),
            ] : null,
            'brouillon' => $brouillon instanceof ReferentielVersion ? [
                'numero' => $brouillon->getNumero(),
                'date_effet' => $brouillon->getDateEffet()->format('Y-m-d'),
            ] : null,
            'lignes' => array_map(
                static fn (ReferentielLigne $l): array => [
                    'cle' => $l->getCle(),
                    'priorite' => $l->getPriorite(),
                    'variante' => $l->getVariante()->value,
                    'valeurs' => $l->getValeurs(),
                    'motif' => $l->getMotif(),
                    'actif' => $l->isActif(),
                ],
                $lignes,
            ),
        ];
    }

    /**
     * Libellés des codes SROT, pour l'infobulle des codes dans les tables.
     *
     * @return array{depenses: array<string, string>, recettes: array<string, string>}
     */
    private function libellesCodes(): array
    {
        $depenses = [];
        foreach ($this->rubriqueDepenseRepository->listerAPlat() as $r) {
            if ($r instanceof RubriqueDepense) {
                $depenses[$r->getCode()] = $r->getLibelle();
            }
        }
        $recettes = [];
        foreach ($this->rubriqueRecetteRepository->listerAPlat() as $r) {
            if ($r instanceof RubriqueRecette) {
                $recettes[$r->getCode()] = $r->getLibelle();
            }
        }

        return ['depenses' => $depenses, 'recettes' => $recettes];
    }
}
