<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

final class FormatGPersonnel extends FormatGrilleCommune
{
    public function code(): string
    {
        return 'G-PERSONNEL';
    }

    public function libelle(): string
    {
        return 'États liquidatifs — grille PERSONNEL';
    }

    public function lignesModele(): array
    {
        return [
            ['code' => 'SOLDE_PERM', 'libelle' => 'Solde permanente (N)'],
            ['code' => 'MONP', 'libelle' => 'Main d\'œuvre non permanente (P)'],
            ['code' => 'RAPPEL', 'libelle' => 'Rappel (O)'],
            ['code' => 'PERS_AUTRES', 'libelle' => 'Autres dépenses de personnel'],
            ['code' => 'PENSIONS', 'libelle' => 'Pensions (AF)'],
            ['code' => 'TRANSF_AUTRES', 'libelle' => 'Autres transferts'],
        ];
    }
}