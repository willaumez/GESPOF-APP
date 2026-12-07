<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

final class FormatGFacilites extends FormatGrilleCommune
{
    public function code(): string
    {
        return 'G-FACILITES';
    }

    public function libelle(): string
    {
        return 'Facilités bancaires (SCR)';
    }

    public function lignesModele(): array
    {
        $banques = ['BICIG', 'BGFIBANK', 'CDC', 'CITIBANK', 'ECOBANK', 'ORABANK', 'UBA', 'UGB', 'ABT'];
        $lignes = [];
        foreach ($banques as $b) {
            $lignes[] = ['code' => $b.'_TIR', 'libelle' => $b.' — tirage'];
            $lignes[] = ['code' => $b.'_PRI', 'libelle' => $b.' — remboursement principal'];
            $lignes[] = ['code' => $b.'_INT', 'libelle' => $b.' — remboursement intérêt'];
        }

        return $lignes;
    }
}