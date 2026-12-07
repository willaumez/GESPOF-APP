<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Support;

use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;

/**
 * Lignes des grilles auxiliaires — codes = cellules Excel (SPEC §6.5 / lot 6).
 * Les codes SROT sont portés par le modèle Imputations (CSV 42), pas ici.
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
                self::l('d13', 'Principal · Bancaire (D13)'),
                self::l('d14', 'Principal · Moratoire (D14)'),
                self::l('d15', 'Principal · Divers (D15)'),
                self::l('d16', 'Principal · Emprunt obligataire (D16)'),
                self::l('d19', 'Intérêts · Moratoire / divers (D19)'),
                self::l('d20', 'Intérêts · DGCP (D20)'),
                self::l('d21', 'Intérêt bancaire intérieure (D21)'),
                self::l('d26', 'Principal ext. · PCOD / bilatérale (D26)'),
                self::l('d27', 'Principal ext. · Multilatérale (D27)'),
                self::l('d28', 'Principal ext. · Autres bilatéraux (D28)'),
                self::l('d29', 'Principal ext. · Obligations internationales (D29)'),
                self::l('d31', 'Intérêts ext. · PCOD / bilatérale (D31)'),
                self::l('d32', 'Intérêts ext. · Multilatérale (D32)'),
                self::l('d33', 'Intérêts ext. · Autres bilatéraux (D33)'),
                self::l('d34', 'Intérêts ext. · Commissions (D34)'),
                self::l('d35', 'Intérêts ext. · Dette commerciale (D35)'),
            ],
            TypeGrille::RECAP_BTA_OTA => [
                // Récap en FCFA malgré l'en-tête « millions » (E-10 / SPEC §6.5).
                self::l('c3', 'BTA tirages courants (C3)'),
                self::l('c4', 'BTA remboursements (C4)'),
                self::l('c5', 'Intérêts BTA (C5)'),
                self::l('c6', 'BTA tirages complémentaires (C6)'),
                self::l('c7', 'OTA émission (C7)'),
                self::l('c8', 'OTA capital (C8)'),
                self::l('c9', 'OTA capital complémentaire (C9)'),
                self::l('c10', 'OTA émission complémentaire (C10)'),
                self::l('c11', 'Intérêts OTA (C11)'),
                self::l('c12', 'Intérêts OTA complémentaires (C12)'),
            ],
            TypeGrille::FACILITES_AGIOS => [
                self::l('c34', 'Tirages facilités (C34)', 'AAE2'),
                self::l('c35', 'Remboursements facilités (C35)', 'AAC'),
                self::l('c36', 'Intérêts facilités (C36)', 'T'),
            ],
            TypeGrille::FACILITES => [
                self::l('c34', 'Tirages facilités (C34)'),
                self::l('c35', 'Remboursements facilités (C35)'),
                self::l('c36', 'Intérêts facilités remboursés (C36)'),
            ],
            TypeGrille::AGIOS => [
                self::l('4701-103', 'Facilités 4701-103'),
                self::l('4701-303', 'BTA 4701-303'),
                self::l('4701-101', 'Agios 4701-101'),
                self::l('4701-104', 'Frais et commissions étrangers'),
                self::l('4701-105', 'Frais banques'),
                self::l('4701-106', 'Frais CDC'),
                self::l('4701-301', 'Intérêts dette flottante'),
                self::l('4701-302', 'Intérêts avances de trésorerie'),
                self::l('4701-306', 'Intérêts provision PID'),
                self::l('4701-201', 'Pertes de change'),
                self::l('4754-101', 'Gains de change'),
                // C10 = total agios (feuille « Agios et intérêts sur facilités »)
                self::l('c10', 'Total agios et commissions (C10)'),
            ],
            TypeGrille::FONDS_COVID => [
                self::l('riposte_c55', 'Riposte · Fonctionnement (C55)'),
                self::l('riposte_c30', 'Riposte · Investissement (C30)'),
                self::l('solidarite_c28', 'Solidarité · Emplois C28'),
                self::l('solidarite_c36', 'Solidarité · Emplois C36'),
            ],
            // Pages de saisie directe (miroir des lignes SAISIE Imputations).
            TypeGrille::PERSONNEL => [
                self::l('l43', 'Solde permanente', 'N'),
                self::l('l44', 'MONP', 'P'),
                self::l('l45', 'Rappel', 'O'),
                self::l('l46', 'Autres dépenses de personnel', null),
                self::l('l48', 'Pensions', 'AF'),
                self::l('l49', 'Autres transferts', null),
            ],
            TypeGrille::RETENUES => [
                self::l('l77', 'Régime Général (4311-1)', null),
                self::l('l78', 'Régime Particulier (4311-2)', null),
                self::l('l79', 'Régime Contractuel (7251-3)', null),
                self::l('l80', 'Retenues assurance maladie (4663-317)', '420'),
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
     * @return list<string>
     */
    public static function codesSrot(): array
    {
        $codes = [];
        foreach (ImputationsModele::lignes() as $m) {
            if (($m['code_srot'] ?? null) !== null && $m['code_srot'] !== '') {
                $codes[] = $m['code_srot'];
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @return list<array{code: string, libelle: string, rubrique_code: ?string, niveau: int, calculable: bool, role?: string, ligne?: int, brute?: ?string}>
     */
    private static function lignesImputation(): array
    {
        $out = [];
        foreach (ImputationsModele::lignes() as $m) {
            $role = $m['role'];
            $calculable = $role === 'CALCULEE' || $role === 'AGREGAT';
            $out[] = [
                'code' => 'l'.$m['ligne'],
                'libelle' => $m['libelle'],
                'rubrique_code' => $m['code_srot'],
                'niveau' => $role === 'AGREGAT' ? 0 : 1,
                'calculable' => $calculable,
                'role' => $role,
                'ligne' => $m['ligne'],
                'brute' => $m['brute'],
            ];
        }

        return $out;
    }

    /**
     * @return array{code: string, libelle: string, rubrique_code: ?string, niveau: int, calculable: bool}
     */
    private static function l(
        string $code,
        string $libelle,
        ?string $rubrique = null,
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
