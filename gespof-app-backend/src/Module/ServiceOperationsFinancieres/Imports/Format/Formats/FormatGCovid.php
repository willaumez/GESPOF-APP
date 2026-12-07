<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

final class FormatGCovid extends FormatGrilleCommune
{
    public function code(): string
    {
        return 'G-COVID';
    }

    public function libelle(): string
    {
        return 'Fonds COVID-19 (Riposte, Solidarité)';
    }

    public function lignesModele(): array
    {
        return [
            ['code' => 'RIP_70218', 'libelle' => 'Riposte — exemple nature'],
            ['code' => 'RIP_221XXX', 'libelle' => 'Riposte — investissement'],
            ['code' => 'SOL_ETAT', 'libelle' => 'Solidarité — apport État'],
        ];
    }
}