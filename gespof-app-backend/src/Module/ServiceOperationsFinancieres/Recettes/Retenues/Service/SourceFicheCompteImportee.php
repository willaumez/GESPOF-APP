<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreRetenue;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\SourceMouvementsRetenues;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\TraitementRetenuesCalcul as Calcul;

/**
 * Fiches de comptes déposées dans Imports › Fiches de comptes (format FICHE-COMPTE : COMPTE, D_CPTA,
 * PIECE, LIBELLE, DEBIT, CREDIT). Pour un compte et un mois, le dépôt le plus récent qui en contient
 * l'emporte : déposer la fiche corrigée d'un mois remplace ce mois, sans toucher aux autres.
 */
final class SourceFicheCompteImportee implements SourceMouvementsRetenues
{
    public const PRESET = 'fiches-comptes';

    public function __construct(
        private readonly DepotExcelTemporaireService $depots,
        private readonly LecteurFichierExcelImport $lecteur,
        private readonly FormatImportRegistry $formats,
    ) {
    }

    public function code(): string
    {
        return ParametreRetenue::FICHE;
    }

    public function disponible(): bool
    {
        return true;
    }

    public function lire(int $annee, int $jusquauMois): array
    {
        $format = $this->formats->formatPourSource(self::PRESET);
        $fichiers = [];
        foreach ($this->depots->fichiersDeposes(self::PRESET) as $depot) {
            if (!is_file($depot['fichier_path'])) {
                continue;
            }
            $fichiers[] = [
                'origine' => sprintf('%s (déposé le %s)', $depot['fichier_nom'], substr((string) $depot['depose_le'], 0, 10)),
                // Une ligne à la date illisible est comptée dans « ignorées » par le traitement, pas refusée en bloc.
                'lignes' => $this->lecteur->lireComplet($depot['fichier_path'], $format, datesIllisiblesGardees: true),
            ];
        }

        return Calcul::mouvementsDesFiches($fichiers, $annee, $jusquauMois);
    }
}
