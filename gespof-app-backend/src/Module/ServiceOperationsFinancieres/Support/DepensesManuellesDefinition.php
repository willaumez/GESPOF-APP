<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;

/**
 * Lignes fixes des grilles dépenses manuelles — SPEC §6.5 / ECARTS E-05.
 * Chaque ligne porte son code SROT (plus de résolution par libellé).
 */
final class DepensesManuellesDefinition
{
    /**
     * @return list<array{code: string, libelle: string, rubrique_code: ?string, niveau: int, calculable: bool}>
     */
    public static function lignes(TypeGrille $type): array
    {
        return match ($type) {
            TypeGrille::DETTE_BRUTE => [
                self::l('principal_int', 'Principal · Intérieure', 'AAA'),
                self::l('principal_ext', 'Principal · Extérieure', 'AZ'),
                self::l('interets_int', 'Intérêts · Intérieure', 'Q'),
                self::l('interets_ext', 'Intérêts · Extérieure', 'R'),
            ],
            TypeGrille::RECAP_BTA_OTA => [
                self::l('bta_tirages', 'BTA tirages', 'AAE1'),
                self::l('bta_remboursements', 'BTA remboursements', 'AAB'),
                self::l('ota_emission', 'Émission OTA', 'AAE4'),
                self::l('ota_capital', 'Capital OTA (remboursement)', 'AAE3'),
                self::l('interets_bta', 'Intérêts BTA', 'U'),
                self::l('avance_beac', 'Avance BEAC', 'AAE5'),
                self::l('emprunts_ext', 'Emprunts extérieurs', 'AAE6'),
                self::l('emprunts_int', 'Emprunts intérieurs', 'AAE7'),
                self::l('dts_remboursements', 'DTS remboursements', 'AAD'),
                self::l('dts_tirages', 'DTS tirages', 'AAE9'),
                self::l('appuis_budgetaires', 'Appuis budgétaires', 'AAE8'),
            ],
            TypeGrille::FACILITES_AGIOS => [
                self::l('facilites_tirages', 'Tirages facilités', 'AAE2'),
                self::l('facilites_remboursements', 'Remboursements facilités', 'AAC'),
                self::l('agios', 'Agios et intérêts', 'T'),
            ],
            TypeGrille::FACILITES => [
                self::l('facilites_tirages', 'Tirages facilités', 'AAE2'),
                self::l('facilites_remboursements', 'Remboursements facilités', 'AAC'),
                self::l('facilites_interets', 'Intérêts facilités remboursés', 'T'),
            ],
            TypeGrille::AGIOS => [
                self::l('4701-103', 'Facilités 4701-103', null),
                self::l('4701-303', 'BTA 4701-303', null),
                self::l('4701-101', 'Agios 4701-101', null),
                self::l('4701-104', 'Frais et commissions étrangers', null),
                self::l('4701-105', 'Frais banques', null),
                self::l('4701-106', 'Frais CDC', null),
                self::l('4701-301', 'Intérêts dette flottante', null),
                self::l('4701-302', 'Intérêts avances de trésorerie', null),
                self::l('4701-306', 'Intérêts provision PID', null),
                self::l('4701-201', 'Pertes de change', null),
                self::l('4754-101', 'Gains de change', null),
                self::l('dette_tresor', 'Total Dette Trésor', 'T'),
            ],
            TypeGrille::FONDS_COVID => [
                self::l('riposte_ressources', 'Riposte · Ressources', null),
                self::l('riposte_emplois', 'Riposte · Emplois', 'AO2'),
                self::l('solidarite_ressources', 'Solidarité · Ressources', null),
                self::l('solidarite_emplois', 'Solidarité · Emplois', 'AO3'),
            ],
            TypeGrille::PERSONNEL => [
                self::l('solde_permanente', 'Solde permanente', 'N'),
                self::l('monp', 'MONP', 'P'),
                self::l('rappel', 'Rappel', 'O'),
                self::l('pensions', 'Pensions', 'AF'),
            ],
            TypeGrille::RETENUES => [
                self::l('retenues_pension', 'Retenues pension (CAS)', '410'),
                self::l('retenues_cnamgs', 'Retenues assurance maladie (CNAMGS)', '420'),
            ],
            TypeGrille::IMPUTATIONS => self::lignesImputation(),
            default => [],
        };
    }

    /** @return list<TypeGrille> */
    public static function typesAuxiliaires(): array
    {
        return [
            TypeGrille::DETTE_BRUTE,
            TypeGrille::RECAP_BTA_OTA,
            TypeGrille::FACILITES,
            TypeGrille::AGIOS,
            TypeGrille::FONDS_COVID,
            TypeGrille::PERSONNEL,
            TypeGrille::RETENUES,
        ];
    }

    public static function estTypeManuel(TypeGrille $type): bool
    {
        return in_array($type, [...self::typesAuxiliaires(), TypeGrille::IMPUTATIONS], true);
    }

    /**
     * Codes SROT produits par les grilles manuelles.
     *
     * @return list<string>
     */
    public static function codesSrot(): array
    {
        $codes = [];
        foreach ([...self::typesAuxiliaires(), TypeGrille::IMPUTATIONS] as $type) {
            foreach (self::lignes($type) as $l) {
                if (($l['rubrique_code'] ?? null) !== null && $l['rubrique_code'] !== '') {
                    $codes[] = $l['rubrique_code'];
                }
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @return list<array{code: string, libelle: string, rubrique_code: ?string, niveau: int, calculable: bool}>
     */
    private static function lignesImputation(): array
    {
        // Une ligne par code SROT §6.5 (vue consolidée, recalculée).
        $map = [
            'Q' => 'Intérêts dette intérieure',
            'R' => 'Intérêts dette extérieure',
            'U' => 'Intérêts BTA',
            'T' => 'Facilités et agios',
            'AAA' => 'Principal intérieur DGD',
            'AAE3' => 'Principal / capital OTA',
            'AZ' => 'Principal extérieur',
            'AAB' => 'BTA remboursements',
            'AAE1' => 'BTA tirages',
            'AAC' => 'Facilités remboursements',
            'AAE2' => 'Facilités tirages',
            'N' => 'Solde permanente',
            'P' => 'MONP',
            'O' => 'Rappel',
            'AF' => 'Pensions',
            'AO2' => 'Fonds de riposte',
            'AO3' => 'Fonds de solidarité',
            'AAD' => 'DTS remboursements',
            'AAE4' => 'Émission OTA',
            'AAE5' => 'Avance BEAC',
            'AAE6' => 'Emprunts extérieurs',
            'AAE7' => 'Emprunts intérieurs',
            'AAE9' => 'DTS tirages',
            'AAE8' => 'Appuis budgétaires',
            '410' => 'Retenues pension',
            '420' => 'Retenues assurance maladie',
        ];
        $out = [];
        foreach ($map as $code => $libelle) {
            $c = (string) $code;
            $out[] = self::l($c, $libelle, $c, calculable: true);
        }

        return $out;
    }

    /**
     * @return array{code: string, libelle: string, rubrique_code: ?string, niveau: int, calculable: bool}
     */
    private static function l(
        string $code,
        string $libelle,
        ?string $rubrique,
        int $niveau = 0,
        bool $calculable = false,
    ): array {
        return [
            'code' => $code,
            'libelle' => $libelle,
            'rubrique_code' => $rubrique,
            'niveau' => $niveau,
            'calculable' => $calculable,
        ];
    }
}
