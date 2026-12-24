<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;

/**
 * Onglets de la page « Règles de fléchage » et chaînes de tables qu'ils montrent. Les règles
 * elles-mêmes sont en base (sof_referentiel*, sof_chaine_flechage) ; ici seulement leur
 * regroupement à l'écran. Pur.
 */
final class OngletsFlechage
{
    /**
     * Tables de décision qui se modifient encore ici. Aucune depuis le référentiel « Avances au
     * budget » : toutes les tables sont tenues par un référentiel métier (voir TABLES_REMPLACEES).
     *
     * @var list<string>
     */
    public const TABLES = [];

    /**
     * Tables tenues par un référentiel métier : leurs versions paramétrables ne s'appliquent plus et
     * leurs règles se modifient dans le référentiel. CORR_* : « Correspondants » ; REGLEMENTS :
     * « Règlements sur ordonnances » (règlements et avances au budget, natures ≥ 100) ; CDEL_* :
     * « Crédits délégués » ; ABCD, TITRE_AB, TITRE_AVANCES : « Avances au budget » (TITRE_AB sert aussi
     * aux crédits délégués).
     */
    public const TABLES_REMPLACEES = ['CORR_RECETTES', 'CORR_DEPENSES', 'REGLEMENTS', 'CDEL_EXERCICE', 'CDEL_CODE', 'ABCD', 'TITRE_AB', 'TITRE_AVANCES'];

    /** Référentiel où se modifient les règles d'une table remplacée. */
    public const REFERENTIEL_DES_TABLES_REMPLACEES = [
        'CORR_RECETTES' => 'Référentiels › Correspondants',
        'CORR_DEPENSES' => 'Référentiels › Correspondants',
        'REGLEMENTS' => 'Référentiels › Règlements sur ordonnances',
        'CDEL_EXERCICE' => 'Référentiels › Crédits délégués',
        'CDEL_CODE' => 'Référentiels › Crédits délégués',
        'ABCD' => 'Référentiels › Avances au budget',
        'TITRE_AB' => 'Référentiels › Avances au budget',
        'TITRE_AVANCES' => 'Référentiels › Avances au budget',
    ];

    /**
     * Étape appliquée avant la chaîne CREDITS_DELEGUES par FlechageDeterministeService :
     * l'exercice (courant / arriéré) d'après le n° d'AD.
     */
    public const ETAPE_CDEL_EXERCICE = [
        'etape' => 0,
        'table' => 'CDEL_EXERCICE',
        'entrees' => ['C_REF1' => 'C_REF1'],
        'condition' => null,
        'sortie' => 'EXERCICE',
        'avant_chaine' => true,
    ];

    /**
     * @return list<array{onglet: string, libelle: string, chaines: list<array{code: string, domaine: DomaineFlechage, libelle: string}>}>
     */
    public static function onglets(): array
    {
        return [
            [
                'onglet' => 'av',
                'libelle' => 'Avances au budget',
                'chaines' => [['code' => 'AVANCES_BUDGET', 'domaine' => DomaineFlechage::AVANCE, 'libelle' => 'Avances au budget']],
            ],
            [
                'onglet' => 'ord',
                'libelle' => 'Règlements sur ordonnances',
                'chaines' => [['code' => 'REGLEMENTS_ORDONNANCES', 'domaine' => DomaineFlechage::REGLEMENT, 'libelle' => 'Règlements sur ordonnances']],
            ],
            [
                'onglet' => 'cd',
                'libelle' => 'Crédits délégués',
                'chaines' => [['code' => 'CREDITS_DELEGUES', 'domaine' => DomaineFlechage::CREDIT_DELEGUE, 'libelle' => 'Crédits délégués']],
            ],
        ];
    }

    /** Chaîne de tables d'un domaine ; null pour les correspondants, dont la ligne vient du référentiel. */
    public static function chaine(DomaineFlechage $domaine): ?string
    {
        return match ($domaine) {
            DomaineFlechage::CORRESP_RECETTE, DomaineFlechage::CORRESP_DEPENSE => null,
            DomaineFlechage::AVANCE => 'AVANCES_BUDGET',
            DomaineFlechage::REGLEMENT => 'REGLEMENTS_ORDONNANCES',
            DomaineFlechage::CREDIT_DELEGUE => 'CREDITS_DELEGUES',
        };
    }

    /**
     * Étapes appliquées avant la chaîne du domaine (hors sof_chaine_flechage).
     *
     * @return list<array<string, mixed>>
     */
    public static function etapesAvantChaine(DomaineFlechage $domaine): array
    {
        return $domaine === DomaineFlechage::CREDIT_DELEGUE ? [self::ETAPE_CDEL_EXERCICE] : [];
    }

    /** Nomenclature où chercher le libellé d'un code SROT du domaine. */
    public static function nomenclature(DomaineFlechage $domaine): string
    {
        return $domaine === DomaineFlechage::CORRESP_RECETTE ? 'recettes' : 'depenses';
    }

    /** Page « Dépenses automatisées » d'un domaine (couverture, lien vers les lignes non fléchées). */
    public static function pageDepenses(DomaineFlechage $domaine): ?string
    {
        return match ($domaine) {
            DomaineFlechage::AVANCE => 'avances',
            default => null,
        };
    }

    /**
     * Valeurs citées dans une cellule de condition : « !REG|TPG » → REG, TPG. Les comparaisons
     * (>=700), intervalles (1..5), jokers et cellules vides n'en donnent aucune.
     *
     * @return list<string>
     */
    public static function valeursCitees(string $cellule): array
    {
        $c = trim($cellule);
        if (str_starts_with($c, '!')) {
            $c = substr($c, 1);
        }
        if ($c === '' || $c === '*' || $c === '(vide)'
            || preg_match('/^(<=|>=|<|>)\s*-?\d/', $c) === 1
            || preg_match('/^-?\d+\.\.-?\d+$/', $c) === 1) {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode('|', $c)),
            static fn (string $v): bool => $v !== '',
        ));
    }
}
