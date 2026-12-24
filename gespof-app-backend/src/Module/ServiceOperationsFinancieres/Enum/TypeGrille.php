<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum TypeGrille: string
{
    case PLAN_DGI = 'PLAN_DGI';
    case PLAN_DGH = 'PLAN_DGH';
    case PLAN_DGDDI = 'PLAN_DGDDI';
    case PLAN_DETTE = 'PLAN_DETTE';
    case PLAN_TITRES = 'PLAN_TITRES';

    /** Dépenses manuelles — SPEC §6.5 / ECARTS E-05. */
    case DETTE_BRUTE = 'DETTE_BRUTE';
    case RECAP_BTA_OTA = 'RECAP_BTA_OTA';
    /** @deprecated Conservé pour migration / lots historiques — préférer FACILITES ou AGIOS. */
    case FACILITES_AGIOS = 'FACILITES_AGIOS';
    case FACILITES = 'FACILITES';
    case AGIOS = 'AGIOS';
    case FONDS_COVID = 'FONDS_COVID';
    case PERSONNEL = 'PERSONNEL';
    /** Ancienne grille « Retenues » : plus de page ni de saisie (chaîne Recettes › Retenues). Gardée pour lire les grilles enregistrées, que la chaîne reprend. */
    case RETENUES = 'RETENUES';
    case IMPUTATIONS = 'IMPUTATIONS';

    public function libelle(): string
    {
        return match ($this) {
            self::PLAN_DGI => 'Plan de trésorerie DGI',
            self::PLAN_DGH => 'Plan de trésorerie DGH',
            self::PLAN_DGDDI => 'Plan de trésorerie DGDDI',
            self::PLAN_DETTE => 'Service de la dette (DGD)',
            self::PLAN_TITRES => 'Programme d\'émission des titres',
            self::DETTE_BRUTE => 'Dette publique (Dette Brute)',
            self::RECAP_BTA_OTA => 'Récap BTA / OTA',
            self::FACILITES_AGIOS => 'Facilités et agios (legacy)',
            self::FACILITES => 'Facilités',
            self::AGIOS => 'Agios et frais bancaires',
            self::FONDS_COVID => 'Fonds COVID-19 (Riposte / Solidarité)',
            self::PERSONNEL => 'Solde, MONP et pensions',
            self::RETENUES => 'Retenues pension et CNAMGS',
            self::IMPUTATIONS => 'Imputations dépenses',
        };
    }

    /** Unité d'import source (stockage toujours FCFA). */
    public function uniteImportDefaut(): string
    {
        return match ($this) {
            self::PLAN_DGI, self::PLAN_DGH, self::PLAN_DETTE, self::PLAN_TITRES => 'MILLIONS',
            self::PLAN_DGDDI => 'FCFA',
            self::DETTE_BRUTE, self::RECAP_BTA_OTA, self::FACILITES_AGIOS,
            self::FACILITES, self::AGIOS,
            self::FONDS_COVID, self::PERSONNEL, self::RETENUES, self::IMPUTATIONS => 'FCFA',
        };
    }
}
