<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

final class FormatGAgios extends FormatGrilleCommune
{
    public function code(): string
    {
        return 'G-AGIOS';
    }

    public function libelle(): string
    {
        return 'Agios et frais bancaires (SCR)';
    }

    public function lignesModele(): array
    {
        return [
            ['code' => '4701-103', 'libelle' => 'Facilités'],
            ['code' => '4701-303', 'libelle' => 'BTA'],
            ['code' => '4701-101', 'libelle' => 'Agios'],
            ['code' => '4701-104', 'libelle' => 'Frais et commissions étrangers'],
            ['code' => '4701-105', 'libelle' => 'Frais banques'],
            ['code' => '4701-106', 'libelle' => 'Frais CDC'],
            ['code' => '4701-301', 'libelle' => 'Intérêts dette flottante'],
            ['code' => '4701-302', 'libelle' => 'Intérêts sur avances de trésorerie'],
            ['code' => '4701-306', 'libelle' => 'Intérêts sur provision PID'],
            ['code' => '4701-201', 'libelle' => 'Pertes de change'],
            ['code' => '4754-101', 'libelle' => 'Gains de change'],
        ];
    }
}