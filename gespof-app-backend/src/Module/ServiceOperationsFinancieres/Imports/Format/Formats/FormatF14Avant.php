<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.3 — RAP avant BOP (fichier fixe). */
final class FormatF14Avant extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F14-AVANT';
    }

    public function libelle(): string
    {
        return 'RAP avant BOP';
    }

    public function colonnes(): array
    {
        $format = new FormatF14Bop();
        $cols = $format->colonnes();
        foreach ($cols as $i => $col) {
            if ($col->nomCanonique === 'MINISTERE') {
                $cols[$i] = ColonneDefinition::texte('MINISTERE', false, ['MINISTÈRE']);
            }
            if ($col->nomCanonique === 'NATURE') {
                $cols[$i] = ColonneDefinition::texte('NATURE', true);
            }
        }

        return $cols;
    }
}