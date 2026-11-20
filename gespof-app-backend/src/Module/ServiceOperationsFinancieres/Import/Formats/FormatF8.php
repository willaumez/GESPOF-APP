<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Import\Formats;

use App\Module\ServiceOperationsFinancieres\Import\ColonneDefinition;

/** RUSID 4663-218 (MCPT). */
final class FormatF8 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F8';
    }

    public function libelle(): string
    {
        return 'RUSID 4663-218';
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::texte('C_IT', true, ['COMPTE']),
            ColonneDefinition::date('D_CPTA', true),
            ColonneDefinition::montant('M_REGL', true, ['MONTANT']),
            ColonneDefinition::texte('LIBELLE', false, ['LIBELLÉ']),
        ];
    }
}