<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

final class FormatGDette extends FormatGrilleCommune
{
    public function code(): string
    {
        return 'G-DETTE';
    }

    public function libelle(): string
    {
        return 'Dette — grille DETTE_BRUTE (TDP)';
    }

    public function lignesModele(): array
    {
        return [
            ['code' => 'CAPIB', 'libelle' => '4701-611 bancaire'],
            ['code' => 'CAPIM', 'libelle' => '4701-612 moratoire'],
            ['code' => 'CAPID', 'libelle' => '4701-613 divers'],
            ['code' => 'CAPIO', 'libelle' => '4701-614 emprunt obligataire'],
            ['code' => 'CAPOT', 'libelle' => '4701-615 remboursement capital OTA'],
            ['code' => 'INTIM', 'libelle' => '4701-801 intérêts, moratoire, divers'],
            ['code' => 'INTIC', 'libelle' => '4701-802 DGCP'],
            ['code' => 'INTBI', 'libelle' => '4701-803 intérêt bancaire intérieur'],
            ['code' => 'INTIO', 'libelle' => '4701-304 intérêts OTA'],
            ['code' => 'CAPEB', 'libelle' => '4701-701 PCOD / bilatérale'],
            ['code' => 'CAPEM', 'libelle' => '4701-702 multilatérale'],
            ['code' => 'CAPED', 'libelle' => '4701-703 autres bilatéraux'],
            ['code' => 'CAPOI', 'libelle' => '4701-704 capital obligations internationales'],
            ['code' => 'INTEB', 'libelle' => '4701-901'],
            ['code' => 'INTEM', 'libelle' => '4701-902'],
            ['code' => 'INTEO', 'libelle' => '4701-903'],
            ['code' => 'INTEC', 'libelle' => '4701-904 commissions'],
            ['code' => 'INTDC', 'libelle' => '4701-905 intérêt dette commerciale'],
        ];
    }
}