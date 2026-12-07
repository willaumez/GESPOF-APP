<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

final class FormatGTitres extends FormatGrilleCommune
{
    public function code(): string
    {
        return 'G-TITRES';
    }

    public function libelle(): string
    {
        return 'Titres BTA / OTA (SMC)';
    }

    public function lignesModele(): array
    {
        return [
            ['code' => 'BTA_EMI', 'libelle' => 'Émissions BTA'],
            ['code' => 'BTA_REMB', 'libelle' => 'Remboursements BTA'],
            ['code' => 'BTA_INT_PRE', 'libelle' => 'Intérêts précomptés BTA'],
            ['code' => 'BTA_INT_COU', 'libelle' => 'Intérêts courus BTA'],
            ['code' => 'OTA_EMI', 'libelle' => 'Émissions OTA'],
            ['code' => 'OTA_REMB', 'libelle' => 'Remboursements OTA'],
            ['code' => 'OTA_RACHAT', 'libelle' => 'Rachat OTA'],
            ['code' => 'OTA_INT_COU', 'libelle' => 'Intérêts courus OTA'],
            ['code' => 'OTA_PRIME', 'libelle' => 'Prime d\'émission OTA'],
            ['code' => 'OTA_INT', 'libelle' => 'Intérêts OTA'],
        ];
    }
}