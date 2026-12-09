<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

/**
 * Catalogue page_code → presets Oracle (Actualiser page-scopé).
 */
final class SofPageOracleCatalogue
{
    public const EXECUTION_DEPENSES = 'execution.depenses';
    public const EXECUTION_RAP = 'execution.rap';
    public const DEPENSES_ORDONNANCES = 'depenses.ordonnances';
    public const DEPENSES_AVANCES = 'depenses.avances';
    public const DEPENSES_CDEL = 'depenses.credits-delegues';
    public const DEPENSES_CORRESPONDANTS = 'depenses.correspondants';
    public const DEPENSES_PERSONNEL_RCDD = 'depenses.personnel-rcdd';
    public const RECETTES_DOUANES_RAPPROCHEMENT = 'recettes.douanes.rapprochement';
    public const RECETTES_DOUANES_ANNUELLE = 'recettes.douanes.annuelle';
    public const RECETTES_PETROLE_CONSOLIDATION = 'recettes.petrole.consolidation';
    public const RECETTES_PETROLE_DETAIL = 'recettes.petrole.detail';
    public const RECETTES_PETROLE_DRPHP = 'recettes.petrole.drphp';
    public const RECETTES_PETROLE_BEAC = 'recettes.petrole.beac';
    public const RECETTES_PETROLE_1812 = 'recettes.petrole.1812';
    public const RECETTES_FISCALES = 'recettes.fiscales.appariement';
    public const RECETTES_TVA_RAP = 'recettes.tva.rap';
    public const RECETTES_TVA_RAPPROCHEMENT = 'recettes.tva.rapprochement';
    public const RECETTES_TVA_REMBOURSEMENTS = 'recettes.tva.remboursements';
    public const CUT_MVM = 'cut.mvm';

    /**
     * @return array<string, list<string>>
     */
    public static function tous(): array
    {
        return [
            self::EXECUTION_DEPENSES => ['dc-xrgv', 'dc-xlop', 'ig-avances-etat', 'ig-avances-postes', 'ig-cdel-4742'],
            self::EXECUTION_RAP => ['dc-xrav', 'dc-cdel'],
            self::DEPENSES_ORDONNANCES => ['dc-xrgv'],
            self::DEPENSES_AVANCES => ['ig-avances-etat', 'ig-avances-postes'],
            self::DEPENSES_CDEL => ['ig-cdel-4742', 'dc-cdel'],
            self::DEPENSES_CORRESPONDANTS => [],
            self::DEPENSES_PERSONNEL_RCDD => ['ig-rcdd'],
            self::RECETTES_DOUANES_RAPPROCHEMENT => ['ig-douanes', 'ig-rusid'],
            // Pas d’Oracle : agrège rapprochement / lots déjà enregistrés.
            self::RECETTES_DOUANES_ANNUELLE => [],
            self::RECETTES_PETROLE_CONSOLIDATION => ['ig-petrole-comptes', 'ig-petrole-1812-201'],
            self::RECETTES_PETROLE_DETAIL => ['ig-petrole-comptes', 'ig-petrole-1812-201'],
            self::RECETTES_PETROLE_DRPHP => ['ig-petrole-comptes', 'ig-petrole-1812-201'],
            self::RECETTES_PETROLE_BEAC => ['ig-beac'],
            self::RECETTES_PETROLE_1812 => ['ig-petrole-1812-201'],
            self::RECETTES_FISCALES => ['ig-recettes-fiscales'],
            self::RECETTES_TVA_RAP => ['dc-xrgm-tva', 'dc-xram-tva'],
            self::RECETTES_TVA_RAPPROCHEMENT => ['ig-tva', 'dc-xrgm-tva'],
            self::RECETTES_TVA_REMBOURSEMENTS => ['dc-xrgm-tva', 'dc-xram-tva'],
            self::CUT_MVM => ['ig-mvm-fe'],
        ];
    }

    public static function connu(string $pageCode): bool
    {
        return isset(self::tous()[$pageCode]);
    }

    /**
     * @return list<string>
     */
    public static function presets(string $pageCode): array
    {
        return self::tous()[$pageCode] ?? [];
    }

    public static function libellePreset(string $preset): string
    {
        return match ($preset) {
            'ig-douanes' => 'Import Oracle · Douanes (IG)',
            'ig-rusid' => 'Import Oracle · RUSID',
            'ig-beac' => 'Import Oracle · BEAC',
            'ig-petrole-1812-201' => 'Import Oracle · Pétrole 1812-201',
            'ig-petrole-comptes' => 'Import Oracle · Comptes pétrole',
            'ig-recettes-fiscales' => 'Import Oracle · Recettes fiscales',
            'ig-tva' => 'Import Oracle · TVA',
            'ig-rcdd' => 'Import Oracle · RCDD',
            'ig-avances-etat' => 'Import Oracle · Avances État',
            'ig-avances-postes' => 'Import Oracle · Avances postes',
            'ig-cdel-4742' => 'Import Oracle · CDEL 4742',
            'ig-mvm-fe' => 'Import Oracle · MVM / FE',
            'dc-xrgv' => 'Import Oracle · XRGV',
            'dc-xlop' => 'Import Oracle · XLOP',
            'dc-xrav' => 'Import Oracle · XRAV',
            'dc-cdel' => 'Import Oracle · CDEL',
            'dc-xrgm-tva' => 'Import Oracle · XRGM TVA',
            'dc-xram-tva' => 'Import Oracle · XRAM TVA',
            default => sprintf('Import Oracle · %s', $preset),
        };
    }

    /**
     * Étapes dialog Actualiser (imports listés + synthèse ; validation manuelle ensuite).
     *
     * @return list<array{code: string, libelle: string, pourcentage: int, statut: string}>
     */
    public static function etapesActualisation(string $pageCode): array
    {
        $etapes = [];
        $presets = self::presets($pageCode);

        if ($presets === []) {
            $etapes[] = [
                'code' => 'agregation',
                'libelle' => $pageCode === self::RECETTES_DOUANES_ANNUELLE
                    ? 'Agrégation des mois enregistrés'
                    : 'Préparation des données',
                'pourcentage' => 0,
                'statut' => 'attente',
            ];
        } else {
            foreach ($presets as $preset) {
                $etapes[] = [
                    'code' => 'import:'.$preset,
                    'libelle' => self::libellePreset($preset),
                    'pourcentage' => 0,
                    'statut' => 'attente',
                ];
            }
        }

        $etapes[] = [
            'code' => 'synthese',
            'libelle' => match (true) {
                str_starts_with($pageCode, 'recettes.douanes') => 'Synthèse rapprochement DOMF / DRPHP',
                str_starts_with($pageCode, 'recettes.petrole') => 'Synthèse pétrole',
                str_starts_with($pageCode, 'recettes.tva') => 'Synthèse TVA',
                str_starts_with($pageCode, 'recettes.fiscales') => 'Synthèse recettes fiscales',
                str_starts_with($pageCode, 'depenses') => 'Synthèse dépenses',
                str_starts_with($pageCode, 'execution') => 'Synthèse exécution',
                default => 'Synthèse métier',
            },
            'pourcentage' => 0,
            'statut' => 'attente',
        ];

        $etapes[] = [
            'code' => 'validation',
            'libelle' => 'Validation d’enregistrement',
            'pourcentage' => 0,
            'statut' => 'attente',
        ];

        return $etapes;
    }
}
