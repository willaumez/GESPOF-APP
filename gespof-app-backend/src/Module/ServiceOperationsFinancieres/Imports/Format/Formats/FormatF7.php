<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §2 — Récapitulatif BEAC (export écran REC_BEAC). */
final class FormatF7 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F7';
    }

    public function libelle(): string
    {
        return 'Récapitulatif BEAC';
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::texte('CODE', true, ['C_CODE', 'CODE_BEAC']),
            ColonneDefinition::texte('LIBELLE', false, ['L_CODE', 'LIB']),
            ColonneDefinition::texte('TYPE', false, ['TYPE_RECETTE', 'C_TYPE']),
            ColonneDefinition::montant('MONTANT', true, ['M_RECETTE', 'MONTANT']),
        ];
    }
}