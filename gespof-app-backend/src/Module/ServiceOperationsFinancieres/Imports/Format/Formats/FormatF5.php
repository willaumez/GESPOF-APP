<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** RAP sur mandats TVA (XRAM). */
final class FormatF5 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F5';
    }

    public function libelle(): string
    {
        return 'RAP sur mandats TVA (XRAM)';
    }

    public function colonnes(): array
    {
        $f4 = new FormatF4();

        return array_merge($f4->colonnes(), [
            ColonneDefinition::montant('RAP', true),
        ]);
    }
}