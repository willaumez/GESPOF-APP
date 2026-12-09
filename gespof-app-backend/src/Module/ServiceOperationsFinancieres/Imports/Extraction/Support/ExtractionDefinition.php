<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

/**
 * Preset d'extraction / dépôt (registre déclaratif).
 */
final class ExtractionDefinition
{
    /**
     * @param list<string>              $comptes
     * @param list<string|int>          $natures
     * @param list<string>              $typesOperation
     * @param list<string>              $disponibilites
     * @param list<array{compte: string, nature: string|int, libelle?: string}> $couplesCompteNature
     * @param array<string, mixed>      $parametres
     * @param array{libelle: string, route: string}|null $alimente
     */
    public function __construct(
        public readonly string $code,
        public readonly string $libelle,
        public readonly SourceExtraction $source,
        public readonly CategorieExtraction $categorie,
        public readonly string $groupe,
        public readonly string $ecran,
        public readonly string $format,
        public readonly ?string $sqlFile,
        public readonly PeriodeParDefaut $periode,
        public readonly ?array $alimente = null,
        public readonly ?string $pageDepot = null,
        public readonly array $parametres = [],
        public readonly ?string $refManuel = null,
        public readonly bool $disponible = true,
        public readonly bool $depotExcelUniquement = false,
        public readonly string $motifIndisponible = '',
        public readonly array $comptes = [],
        public readonly array $natures = [],
        public readonly array $typesOperation = ['D'],
        public readonly array $disponibilites = ['N', 'B'],
        public readonly array $couplesCompteNature = [],
        /** Code source LotImport (parametres.source) pour rattacher le dernier lot. */
        public readonly ?string $sourceLot = null,
        /**
         * Affiche le bouton « Extraire » (Oracle).
         * Null = dérivé : sqlFile non null et pas dépôt Excel seul.
         */
        public readonly ?bool $oracleDisponible = null,
        /** Badge « Requête à vérifier » (SQL Williams non validé). */
        public readonly bool $requeteAVerifier = false,
    ) {
    }

    public function oracleDisponible(): bool
    {
        if ($this->oracleDisponible !== null) {
            return $this->oracleDisponible;
        }

        return $this->sqlFile !== null && !$this->depotExcelUniquement;
    }

    public function portee(): PorteeExtraction
    {
        return PorteeExtraction::depuisPeriode($this->periode);
    }

    /**
     * @return array<string, mixed>
     */
    public function serialiser(): array
    {
        $domaine = DomaineExtraction::depuisCategorie($this->categorie);

        return [
            'code' => $this->code,
            'libelle' => $this->libelle,
            'source' => $this->source->value,
            'categorie' => $this->categorie->value,
            'categorie_libelle' => $this->categorie->libelle(),
            'groupe' => $this->groupe,
            'alimente' => $this->alimente,
            'portee' => $this->portee()->value,
            'page_depot' => $this->pageDepot,
            // Alias une version (compat front / outils)
            'famille' => $this->groupe,
            'domaine' => $domaine->value,
            'domaine_libelle' => $domaine->libelle(),
            'ecran' => $this->ecran,
            'format' => $this->format,
            'sql_file' => $this->sqlFile,
            'periode_par_defaut' => $this->periode->value,
            'parametres' => $this->parametres,
            'ref_manuel' => $this->refManuel,
            'disponible' => $this->disponible,
            'depot_excel_uniquement' => $this->depotExcelUniquement,
            'oracle_disponible' => $this->oracleDisponible(),
            'requete_a_verifier' => $this->requeteAVerifier,
            'motif_indisponible' => $this->motifIndisponible,
            'comptes' => $this->comptes,
            'natures' => $this->natures,
            'types_operation' => $this->typesOperation,
            'disponibilites' => $this->disponibilites,
            'couples_compte_nature' => $this->couplesCompteNature,
            'source_lot' => $this->sourceLot ?? $this->code,
        ];
    }
}
