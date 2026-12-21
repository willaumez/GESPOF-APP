<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Support;

/**
 * Plan de suppression d'un exercice ou d'un mois, avec toutes les données rattachées
 * (décision du 2026-12-08 : « tout supprimer, avec confirmation forte », administrateur seul).
 *
 * Établi d'après les clés étrangères réelles de PostgreSQL :
 *  - « supprimer » : DELETE explicite, dans cet ordre (les parents NO ACTION / RESTRICT après
 *    leurs enfants : ajustements, publications SROT, lots importés avant la période ; recettes,
 *    dépenses et périodes avant l'exercice) ;
 *  - « cascade » : supprimé par PostgreSQL avec la période (ON DELETE CASCADE), seulement compté
 *    pour l'aperçu.
 * Les tables enfants des lots, grilles, lois de finances, productions RAP et versions de
 * référentiel suivent leur parent en cascade. Pur : testé par SuppressionExerciceCalculTest.
 */
final class SuppressionExerciceCalcul
{
    public const SUPPRIMER = 'supprimer';
    public const CASCADE = 'cascade';

    /** Ajustements : contre-passations d'abord (auto-référence RESTRICT). */
    public const TABLE_AJUSTEMENTS = 'sof_operation_ajustement';

    /** Enfants de sof_periode en ON DELETE CASCADE. */
    private const CASCADES_PERIODE = [
        'sof_extraction_lancement' => 'Lancements d\'extraction',
        'sof_ligne_flechee' => 'Lignes fléchées',
        'sof_montant_saisi_compte' => 'Montants saisis par compte',
        'sof_point_attention' => 'Points d\'attention',
        'sof_rapport_commentaire' => 'Commentaires de rapport',
        'sof_rapprochement' => 'Rapprochements',
        'sof_recette_fiscale_mode' => 'Recettes fiscales par mode',
    ];

    /** Rattachés à la période par periode_id, sans clé étrangère ou en RESTRICT / NO ACTION. */
    private const PAR_PERIODE = [
        self::TABLE_AJUSTEMENTS => 'Ajustements',
        'sof_srot_publication' => 'Publications SROT',
        'sof_lot_import' => 'Lots importés (et leurs lignes)',
        'sof_grille' => 'Grilles de saisie',
        'sof_page_actualisation' => 'Actualisations de page',
        'sof_page_snapshot' => 'Données de page enregistrées',
    ];

    /** Rattachés à l'exercice et au mois (exercice_annee, mois). */
    private const PAR_MOIS = [
        'sof_recette' => 'Recettes',
        'sof_depense' => 'Dépenses',
        'sof_montant_mensuel' => 'Montants mensuels',
        'sof_balance_ligne' => 'Lignes de balance',
        'sof_hors_srot_valeur' => 'Valeurs hors SROT',
        'sof_srot_archive' => 'Archives SROT',
        'sof_taux_change' => 'Taux de change',
        'sof_fiscal_saisie' => 'Ajustements et reprises des impôts',
    ];

    /** Chaîne des recettes fiscales : rattachée par ses dates ; les opérations suivent en cascade. */
    private const EXECUTION_FISCALE = 'sof_fiscal_execution';

    /** Rattachés à l'exercice seulement : colonne d'année propre à chaque table. */
    private const PAR_EXERCICE = [
        'sof_grille' => ['exercice_annee', 'Grilles de saisie'],
        'sof_loi_finances' => ['exercice_annee', 'Lois de finances'],
        'sof_rap_parametre' => ['exercice', 'Paramètres RAP'],
        'sof_rap_anterieur_lot' => ['exercice_annee', 'Lots RAP antérieurs'],
        'sof_rap_anterieur_ligne' => ['exercice', 'Lignes RAP antérieures'],
        'sof_referentiel_version' => ['exercice_annee', 'Versions de référentiel'],
        'sof_fiche_depot_ligne' => ['exercice_annee', 'Lignes de fiche de dépôts'],
        'sof_fiche_depot_valeur' => ['exercice_annee', 'Valeurs de fiche de dépôts'],
        'sof_resume_execution_production' => ['exercice', 'Productions du résumé d\'exécution'],
        'sof_exec_depenses_production' => ['exercice', 'Productions de l\'exécution des dépenses'],
        'sof_rap_production' => ['exercice', 'Productions RAP'],
        // Mandats, règlements et restes à payer suivent en cascade.
        'sof_tva_execution' => ['exercice_annee', 'Extraction des remboursements de TVA'],
        // Les montants suivent en cascade.
        'sof_correspondant_execution' => ['exercice_annee', 'Extraction des correspondants'],
        'sof_tva_decision' => ['exercice_annee', 'Décisions sur les remboursements de TVA'],
    ];

    /**
     * @return list<array{table: string, libelle: string, condition: string, params: array<string, int>, mode: string}>
     */
    public static function planMois(int $periodeId, int $annee, int $mois): array
    {
        $parPeriode = ['condition' => 'periode_id = :periode', 'params' => ['periode' => $periodeId]];
        $parMois = ['condition' => 'exercice_annee = :annee AND mois = :mois', 'params' => ['annee' => $annee, 'mois' => $mois]];

        $plan = self::cascades($parPeriode);
        foreach (self::PAR_PERIODE as $table => $libelle) {
            $plan[] = ['table' => $table, 'libelle' => $libelle, ...$parPeriode, 'mode' => self::SUPPRIMER];
        }
        foreach (self::PAR_MOIS as $table => $libelle) {
            $plan[] = ['table' => $table, 'libelle' => $libelle, ...$parMois, 'mode' => self::SUPPRIMER];
        }
        array_push($plan, ...self::executionFiscale(
            'EXTRACT(YEAR FROM date_debut) = :annee AND EXTRACT(MONTH FROM date_debut) = :mois',
            $parMois['params'],
        ));
        $plan[] = ['table' => 'sof_periode', 'libelle' => 'Mois', 'condition' => 'id = :periode', 'params' => ['periode' => $periodeId], 'mode' => self::SUPPRIMER];

        return $plan;
    }

    /**
     * @return list<array{table: string, libelle: string, condition: string, params: array<string, int>, mode: string}>
     */
    public static function planExercice(int $annee): array
    {
        $parPeriode = [
            'condition' => 'periode_id IN (SELECT id FROM sof_periode WHERE exercice_annee = :annee)',
            'params' => ['annee' => $annee],
        ];
        $parAnnee = ['condition' => 'exercice_annee = :annee', 'params' => ['annee' => $annee]];

        $plan = self::cascades($parPeriode);
        foreach (self::PAR_PERIODE as $table => $libelle) {
            if ($table === 'sof_grille') {
                continue; // supprimées par année ci-dessous (grilles annuelles et mensuelles)
            }
            $plan[] = ['table' => $table, 'libelle' => $libelle, ...$parPeriode, 'mode' => self::SUPPRIMER];
        }
        foreach (self::PAR_MOIS as $table => $libelle) {
            $plan[] = ['table' => $table, 'libelle' => $libelle, ...$parAnnee, 'mode' => self::SUPPRIMER];
        }
        foreach (self::PAR_EXERCICE as $table => [$colonne, $libelle]) {
            $plan[] = [
                'table' => $table,
                'libelle' => $libelle,
                'condition' => $colonne.' = :annee',
                'params' => ['annee' => $annee],
                'mode' => self::SUPPRIMER,
            ];
        }
        array_push($plan, ...self::executionFiscale('EXTRACT(YEAR FROM date_debut) = :annee', ['annee' => $annee]));
        $plan[] = ['table' => 'sof_periode', 'libelle' => 'Mois', ...$parAnnee, 'mode' => self::SUPPRIMER];
        $plan[] = ['table' => 'sof_exercice', 'libelle' => 'Exercice', 'condition' => 'annee = :annee', 'params' => ['annee' => $annee], 'mode' => self::SUPPRIMER];

        return $plan;
    }

    /** Texte à retaper pour supprimer un exercice : l'année (« 2024 »). */
    public static function confirmationExercice(int $annee): string
    {
        return (string) $annee;
    }

    /** Texte à retaper pour supprimer un mois : « AAAA-MM » (« 2024-03 »). */
    public static function confirmationMois(int $annee, int $mois): string
    {
        return sprintf('%04d-%02d', $annee, $mois);
    }

    /**
     * @param array<string, int> $params
     *
     * @return list<array{table: string, libelle: string, condition: string, params: array<string, int>, mode: string}>
     */
    private static function executionFiscale(string $condition, array $params): array
    {
        return [
            [
                'table' => 'sof_fiscal_operation',
                'libelle' => 'Opérations des recettes fiscales',
                'condition' => 'execution_id IN (SELECT id FROM '.self::EXECUTION_FISCALE.' WHERE '.$condition.')',
                'params' => $params,
                'mode' => self::CASCADE,
            ],
            [
                'table' => self::EXECUTION_FISCALE,
                'libelle' => 'Extractions des recettes fiscales',
                'condition' => $condition,
                'params' => $params,
                'mode' => self::SUPPRIMER,
            ],
        ];
    }

    /**
     * @param array{condition: string, params: array<string, int>} $parPeriode
     *
     * @return list<array{table: string, libelle: string, condition: string, params: array<string, int>, mode: string}>
     */
    private static function cascades(array $parPeriode): array
    {
        $plan = [];
        foreach (self::CASCADES_PERIODE as $table => $libelle) {
            $plan[] = ['table' => $table, 'libelle' => $libelle, ...$parPeriode, 'mode' => self::CASCADE];
        }

        return $plan;
    }
}
