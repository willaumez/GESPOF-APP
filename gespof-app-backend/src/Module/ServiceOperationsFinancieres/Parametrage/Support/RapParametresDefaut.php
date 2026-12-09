<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Parametrage\Support;

use App\Module\ServiceOperationsFinancieres\Execution\Support\CalculRapFiltres;

/**
 * Valeurs par défaut Methods.donnees_rap (SPEC-RAP-production §3).
 */
final class RapParametresDefaut
{
    /** Clés stockées en sof_rap_parametre (P3/P6/P8 = référentiel Exclusions RAP). */
    public const CLES_STOCKEES = [
        'P1', 'P2', 'P4', 'P5', 'P7', 'P9', 'P10', 'P11', 'P12', 'P13', 'P14', 'P15', 'P16', 'P17',
    ];

    public const CLES_REFERENTIEL = ['P3', 'P6', 'P8'];

    /**
     * @return array<string, mixed>
     */
    public static function script(): array
    {
        return [
            'P1' => ['mode' => 'plage_topbar', 'date_fixe' => '2014-01-01'],
            'P2' => 90,
            'P3' => CalculRapFiltres::MDR_EXCLUS_DEFAUT,
            'P4' => 2015,
            'P5' => ['ENT'],
            'P6' => [CalculRapFiltres::NATURE_EXCLUE_AVANT_BOP],
            'P7' => ['ENT'],
            'P8' => [],
            'P9' => CalculRapFiltres::CATEGORIES_AUTORISEES,
            'P10' => 0,
            'P11' => ['5'],
            'P12' => 'nature', // nature | titre
            'P13' => [], // list<{ordonnance, montant, motif}>
            'P14' => [
                ['exercice' => 'ANT', 'categorie' => 'TPG'],
                ['exercice' => 'ANT', 'categorie' => 'ENT'],
                ['exercice' => 'ANT', 'categorie' => 'AGC'],
                ['exercice' => 'CRN', 'categorie' => 'TPG'],
                ['exercice' => 'CRN', 'categorie' => 'ENT'],
                ['exercice' => 'CRN', 'categorie' => 'AGC'],
            ],
            'P15' => ['TYPE', 'ECHÉANCE'],
            'P16' => true,
            'P17' => 'garder_vide', // garder_vide | omettre
        ];
    }

    /**
     * @return array{cle: string, libelle: string, source: string}
     */
    public static function meta(string $cle): array
    {
        $libelles = [
            'P1' => 'Début d\'émission XRAV',
            'P2' => 'Délai de bascule en arriéré (jours)',
            'P3' => 'Modes de règlement exclus (BOP)',
            'P4' => 'Premier exercice BOP retenu',
            'P5' => 'Catégories retenues pour le premier exercice BOP',
            'P6' => 'Natures exclues du RAP avant BOP',
            'P7' => 'Catégories retenues pour le RAP avant BOP',
            'P8' => 'Ordonnances hors RAP',
            'P9' => 'Catégories retenues (toutes sources)',
            'P10' => 'Crédits délégués : seuil de RAP',
            'P11' => 'Titres classés en investissement',
            'P12' => 'Règle de la colonne Invest',
            'P13' => 'Ajustements de RAP par ordonnance',
            'P14' => 'Ordre des vues',
            'P15' => 'Tri des lignes',
            'P16' => 'Inclure RAP Synthèse (2) dans l\'état final',
            'P17' => 'Vues de l\'exercice vides dans l\'état final',
        ];

        return [
            'cle' => $cle,
            'libelle' => $libelles[$cle] ?? $cle,
            'source' => in_array($cle, self::CLES_REFERENTIEL, true) ? 'exclusions_rap' : 'sof_rap_parametre',
        ];
    }
}
