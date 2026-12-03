<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Analyses;

use App\Module\ServiceOperationsFinancieres\Support\SrotAgregats;

/**
 * Lignes ANALYSE_LIGNES (lot 13) — seed stable hors DB.
 *
 * @phpstan-type LigneDef array{
 *   analyse: string,
 *   ordre: int,
 *   code: string,
 *   libelle: string,
 *   type: string,
 *   composition: list<string>
 * }
 */
final class AnalyseLignesSeed
{
    public const RECETTES_BUDGETAIRES = 'recettes-budgetaires';
    public const RECETTES_MENSUALISEES = 'recettes-mensualisees';
    public const COMPARAISON_N1 = 'comparaison-n1';
    public const HORS_EXCEPTIONNELLES = 'hors-exceptionnelles';
    public const RECETTES_AFFECTEES = 'recettes-affectees';
    public const TIRAGES = 'tirages';
    public const AUTRES_RECETTES = 'autres-recettes';
    public const TITRISATION = 'titrisation-charges';

    /**
     * @return list<string>
     */
    public static function analyses(): array
    {
        return [
            self::RECETTES_BUDGETAIRES,
            self::RECETTES_MENSUALISEES,
            self::COMPARAISON_N1,
            self::HORS_EXCEPTIONNELLES,
            self::RECETTES_AFFECTEES,
            self::TIRAGES,
            self::AUTRES_RECETTES,
            self::TITRISATION,
        ];
    }

    /**
     * @return list<LigneDef>
     */
    public static function lignes(string $analyse): array
    {
        return match ($analyse) {
            self::RECETTES_BUDGETAIRES,
            self::RECETTES_MENSUALISEES,
            self::COMPARAISON_N1,
            self::HORS_EXCEPTIONNELLES => self::lignesRecettesBudgetaires(),
            self::RECETTES_AFFECTEES => self::lignesRecettesAffectees(),
            self::TIRAGES => self::lignesTirages(),
            self::AUTRES_RECETTES => self::lignesAutresRecettes(),
            self::TITRISATION => self::lignesTitrisation(),
            default => [],
        };
    }

    /**
     * @return list<LigneDef>
     */
    private static function lignesRecettesBudgetaires(): array
    {
        $o = 0;
        $l = [];
        $add = static function (string $code, string $lib, string $type, array $comp) use (&$o, &$l): void {
            ++$o;
            $l[] = [
                'analyse' => self::RECETTES_BUDGETAIRES,
                'ordre' => $o,
                'code' => $code,
                'libelle' => $lib,
                'type' => $type,
                'composition' => $comp,
            ];
        };

        $add('PET', 'Pétrole', 'SOUS_TOTAL', SrotAgregats::codesPetrole());
        foreach ([
            '103' => 'I.S. sociétés pétrolières',
            '211' => 'Dividendes',
            '261' => 'Redevance',
            '263' => 'Redevance superficiaire',
            '262' => 'Profit oil',
            '265' => 'Profit gaz',
            '264' => 'Discount et boni',
            '266' => 'Autres recettes pétrolières',
        ] as $c => $lib) {
            $add((string) $c, $lib, 'DETAIL', [(string) $c]);
        }

        $add('FIS', 'Recettes fiscales', 'SOUS_TOTAL', array_merge(
            SrotAgregats::codesDouanes(),
            SrotAgregats::codesFiscalesHorsDouanes(),
            ['200'],
        ));
        $add('300', 'Douanes', 'DETAIL', ['300']);
        $add('200', 'Recettes à répartir (DRHP / impôts)', 'DETAIL', ['200']);

        $add('NF', 'Recettes non fiscales', 'SOUS_TOTAL', SrotAgregats::codesNonFiscales());
        foreach (SrotAgregats::codesNonFiscales() as $c) {
            $add((string) $c, 'Code '.$c, 'DETAIL', [(string) $c]);
        }

        $add('COT', 'Cotisations sociales', 'SOUS_TOTAL', SrotAgregats::codesCotisationsSociales());
        foreach (SrotAgregats::codesCotisationsSociales() as $c) {
            $add((string) $c, 'Code '.$c, 'DETAIL', [(string) $c]);
        }

        $add('DONS', 'Dons, legs et fonds de concours', 'SOUS_TOTAL', []);
        $add('PROPRES', 'Recettes propres', 'SOUS_TOTAL', array_merge(
            SrotAgregats::codesPetrole(),
            SrotAgregats::codesDouanes(),
            SrotAgregats::codesFiscalesHorsDouanes(),
            SrotAgregats::codesNonFiscales(),
            ['200'],
        ));
        $add('TOTAL', 'Recettes budgétaires', 'TOTAL', array_merge(
            SrotAgregats::codesPetrole(),
            SrotAgregats::codesDouanes(),
            SrotAgregats::codesFiscalesHorsDouanes(),
            SrotAgregats::codesNonFiscales(),
            SrotAgregats::codesCotisationsSociales(),
            ['200'],
            SrotAgregats::codesAutresRecettesBudgetaires(),
        ));

        // Codes affectés 310–319 inclus dans total via codesAutres (évite double 190…)
        // Ajustement TOTAL : aligné CSV 51 = pétrole + hors pétrole (dont 200 + affectées/cotis dans hors pétrole)
        // Recalcule TOTAL comme somme codes détail uniques.
        $codesTotal = array_values(array_unique(array_merge(
            SrotAgregats::codesPetrole(),
            SrotAgregats::codesDouanes(),
            SrotAgregats::codesFiscalesHorsDouanes(),
            SrotAgregats::codesNonFiscales(),
            SrotAgregats::codesCotisationsSociales(),
            SrotAgregats::codesAutresRecettesBudgetaires(),
            ['200'],
        )));
        foreach ($l as &$row) {
            if ($row['code'] === 'TOTAL') {
                $row['composition'] = $codesTotal;
            }
            if ($row['code'] === 'FIS') {
                // Fiscales acceptance : douanes + DGI(200) + autres fiscales hors pétrole codes
                // CSV 51 « recettes fiscales » agrégat ≈ douanes + impôts DGI via 200
                $row['composition'] = array_merge(SrotAgregats::codesDouanes(), SrotAgregats::codesFiscalesHorsDouanes(), ['200']);
            }
        }
        unset($row);

        return $l;
    }

    /**
     * @return list<LigneDef>
     */
    private static function lignesRecettesAffectees(): array
    {
        return [
            ['analyse' => self::RECETTES_AFFECTEES, 'ordre' => 1, 'code' => 'PT', 'libelle' => 'Recettes affectées PT', 'type' => 'SOUS_TOTAL', 'composition' => ['310', '311', '312', '313', '314', '314A', '315', '315A', '316', '319']],
            ['analyse' => self::RECETTES_AFFECTEES, 'ordre' => 2, 'code' => 'CNAMGS', 'libelle' => 'CNAMGS', 'type' => 'SOUS_TOTAL', 'composition' => ['190', '189', '420']],
            ['analyse' => self::RECETTES_AFFECTEES, 'ordre' => 3, 'code' => 'PENS', 'libelle' => 'Pensions', 'type' => 'SOUS_TOTAL', 'composition' => ['410']],
            ['analyse' => self::RECETTES_AFFECTEES, 'ordre' => 4, 'code' => 'COL', 'libelle' => 'Collectivités locales', 'type' => 'SOUS_TOTAL', 'composition' => []],
            ['analyse' => self::RECETTES_AFFECTEES, 'ordre' => 5, 'code' => 'TOTAL', 'libelle' => 'Total recettes affectées', 'type' => 'TOTAL', 'composition' => SrotAgregats::codesRecettesAffectees()],
        ];
    }

    /**
     * @return list<LigneDef>
     */
    private static function lignesTirages(): array
    {
        // Codes financement / tirages SROT (SPEC §8.5) — montants via montant_mensuel.
        $fin = SrotAgregats::codesEmpruntsFinancement();

        return [
            ['analyse' => self::TIRAGES, 'ordre' => 1, 'code' => 'TOTAL', 'libelle' => 'Total tirages', 'type' => 'TOTAL', 'composition' => $fin],
            ['analyse' => self::TIRAGES, 'ordre' => 2, 'code' => 'EXT', 'libelle' => 'Extérieure', 'type' => 'SOUS_TOTAL', 'composition' => ['AUU', 'AV', 'AW']],
            ['analyse' => self::TIRAGES, 'ordre' => 3, 'code' => 'EXT_PROJ', 'libelle' => 'Prêts projets', 'type' => 'TITRE', 'composition' => ['AUU']],
            ['analyse' => self::TIRAGES, 'ordre' => 4, 'code' => 'EXT_PROJ_BIL', 'libelle' => 'Bilatérale', 'type' => 'DETAIL', 'composition' => ['AUU']],
            ['analyse' => self::TIRAGES, 'ordre' => 5, 'code' => 'EXT_PROJ_COM', 'libelle' => 'Commerciale', 'type' => 'DETAIL', 'composition' => ['AV']],
            ['analyse' => self::TIRAGES, 'ordre' => 6, 'code' => 'EXT_PROJ_MUL', 'libelle' => 'Multilatérale', 'type' => 'DETAIL', 'composition' => ['AW']],
            ['analyse' => self::TIRAGES, 'ordre' => 7, 'code' => 'EXT_PROG', 'libelle' => 'Prêts programmes', 'type' => 'TITRE', 'composition' => ['AX']],
            ['analyse' => self::TIRAGES, 'ordre' => 8, 'code' => 'EXT_PROG_BIL', 'libelle' => 'Bilatérale', 'type' => 'DETAIL', 'composition' => ['AX']],
            ['analyse' => self::TIRAGES, 'ordre' => 9, 'code' => 'EXT_PROG_MUL', 'libelle' => 'Multilatérale', 'type' => 'DETAIL', 'composition' => ['AY']],
            ['analyse' => self::TIRAGES, 'ordre' => 10, 'code' => 'EXT_MF', 'libelle' => 'Marché financier', 'type' => 'DETAIL', 'composition' => ['AY2']],
            ['analyse' => self::TIRAGES, 'ordre' => 11, 'code' => 'INT', 'libelle' => 'Intérieure', 'type' => 'SOUS_TOTAL', 'composition' => ['AY3']],
            ['analyse' => self::TIRAGES, 'ordre' => 12, 'code' => 'INT_MF', 'libelle' => 'Marché financier', 'type' => 'DETAIL', 'composition' => ['AY3']],
        ];
    }

    /**
     * @return list<LigneDef>
     */
    private static function lignesAutresRecettes(): array
    {
        $autres = SrotAgregats::codesAutresRecettesBudgetaires();

        return [
            ['analyse' => self::AUTRES_RECETTES, 'ordre' => 1, 'code' => 'DONS', 'libelle' => 'Dons, legs et fonds de concours', 'type' => 'DETAIL', 'composition' => array_slice($autres, 0, 1)],
            ['analyse' => self::AUTRES_RECETTES, 'ordre' => 2, 'code' => 'CESS', 'libelle' => 'Cessions d\'actifs', 'type' => 'DETAIL', 'composition' => array_slice($autres, 1, 1)],
            ['analyse' => self::AUTRES_RECETTES, 'ordre' => 3, 'code' => 'AUT', 'libelle' => 'Autres recettes', 'type' => 'DETAIL', 'composition' => array_slice($autres, 2)],
            ['analyse' => self::AUTRES_RECETTES, 'ordre' => 4, 'code' => 'TOTAL', 'libelle' => 'Total', 'type' => 'TOTAL', 'composition' => $autres],
        ];
    }

    /**
     * @return list<LigneDef>
     */
    private static function lignesTitrisation(): array
    {
        $lignes = [];
        $o = 0;
        foreach (['BTA', 'OTA'] as $bloc) {
            foreach ([
                'emissions' => 'Émissions',
                'titrisation' => 'Titrisation',
                'reprofilage_nouv' => 'Nouvelle dette de reprofilage',
                'reprofilage' => 'Dette reprofilée',
                'remboursements' => 'Remboursements',
                'rachat' => 'Rachat',
                'interets_precomptes' => 'Intérêts précomptés',
                'interets_courus' => 'Intérêts courus',
                'encours' => 'Encours',
            ] as $suffix => $lib) {
                if ($bloc === 'OTA' && $suffix === 'interets_courus') {
                    ++$o;
                    $lignes[] = ['analyse' => self::TITRISATION, 'ordre' => $o, 'code' => 'OTA_prime', 'libelle' => 'OTA · Prime d\'émission', 'type' => 'DETAIL', 'composition' => [], 'source_manquante' => true];
                    ++$o;
                    $lignes[] = ['analyse' => self::TITRISATION, 'ordre' => $o, 'code' => 'OTA_interets', 'libelle' => 'OTA · Intérêts', 'type' => 'DETAIL', 'composition' => [], 'source_manquante' => true];
                }
                ++$o;
                $lignes[] = [
                    'analyse' => self::TITRISATION,
                    'ordre' => $o,
                    'code' => $bloc.'_'.$suffix,
                    'libelle' => $bloc.' · '.$lib,
                    'type' => 'DETAIL',
                    'composition' => [],
                    'source_manquante' => true,
                ];
            }
        }
        ++$o;
        $lignes[] = ['analyse' => self::TITRISATION, 'ordre' => $o, 'code' => 'ENCOURS_TOTAL', 'libelle' => 'Encours total', 'type' => 'TOTAL', 'composition' => [], 'source_manquante' => true];
        ++$o;
        $lignes[] = ['analyse' => self::TITRISATION, 'ordre' => $o, 'code' => 'FLUX_NET', 'libelle' => 'Flux net', 'type' => 'TOTAL', 'composition' => [], 'source_manquante' => true];

        return $lignes;
    }
}
