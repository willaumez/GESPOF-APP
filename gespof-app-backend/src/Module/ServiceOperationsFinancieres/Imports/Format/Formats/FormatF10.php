<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** Correspondants (DSI) — grille catégorie / compte / mois. */
final class FormatF10 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F10';
    }

    public function libelle(): string
    {
        return 'Correspondants (DSI)';
    }

    public function colonnes(): array
    {
        $cols = [
            ColonneDefinition::texte('CATEGORIE', true, ['CATÉGORIE', 'CATEG']),
            ColonneDefinition::texte('C_IT', true, ['COMPTE', 'N_COMPTE']),
            ColonneDefinition::texte('LIBELLE', true, ['LIBELLÉ', 'LIB']),
        ];
        $mois = ['M01', 'M02', 'M03', 'M04', 'M05', 'M06', 'M07', 'M08', 'M09', 'M10', 'M11', 'M12'];
        foreach ($mois as $m) {
            $cols[] = ColonneDefinition::montant($m);
        }

        return $cols;
    }
}