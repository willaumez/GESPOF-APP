<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.3 — RAP mode BOP (XRAV). */
final class FormatF14Bop extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F14-BOP';
    }

    public function libelle(): string
    {
        return 'RAP mode BOP (XRAV)';
    }

    public function colonnes(): array
    {
        $ordre = [
            'ECHEANCE', 'TYPE', 'EX', 'ORDONNANCE', 'N_LIG', 'D_EMIS', 'MIN', 'MINISTERE', 'MIS', 'MISSION',
            'PROG', 'PROGRAMME', 'ACT', 'TIT', 'TITRE', 'BOP', 'UO', 'LIB_UO', 'PC', 'LIB_PC', 'NAT', 'NATURE',
            'MDR', 'MATRIC', 'NOM', 'M_BRUT', 'RAP', 'D_VISA', 'OBJET', 'C_BLOCAG', 'L_BLOCAG', 'C_CATEG', 'ORIG',
        ];
        $oblig = [
            'ECHEANCE' => true, 'EX' => true, 'ORDONNANCE' => true, 'D_EMIS' => true,
            'TIT' => true, 'NAT' => true, 'MDR' => true, 'RAP' => true, 'C_CATEG' => true,
        ];
        $out = [];
        foreach ($ordre as $nom) {
            $ob = $oblig[$nom] ?? false;
            $out[] = match ($nom) {
                'ECHEANCE', 'D_EMIS', 'D_VISA' => ColonneDefinition::date($nom, $ob),
                'M_BRUT', 'RAP' => ColonneDefinition::montant($nom, $ob),
                default => ColonneDefinition::texte($nom, $ob),
            };
        }

        return $out;
    }
}