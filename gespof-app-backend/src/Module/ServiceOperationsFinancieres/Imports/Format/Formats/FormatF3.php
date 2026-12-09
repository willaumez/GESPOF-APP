<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.2 — Ordonnances visées (XLOP). */
final class FormatF3 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F3';
    }

    public function libelle(): string
    {
        return 'Ordonnances visées (XLOP)';
    }

    public function colonnes(): array
    {
        $ordre = [
            'ECHEANCE', 'TYPE', 'EX', 'ORDONNANCE', 'N_LIG', 'D_EMIS', 'MIN', 'MINISTERE', 'MIS', 'MISSION',
            'PROG', 'PROGRAMME', 'ACT', 'TIT', 'TITRE', 'BOP', 'UO', 'LIB_UO', 'PC', 'LIB_PC', 'NAT', 'NATURE',
            'MDR', 'MATRIC', 'NOM', 'M_BRUT', 'M_NET', 'M_REGL', 'M_RAP', 'D_VISA', 'OBJET', 'C_BLOCAG',
            'L_BLOCAG', 'C_CATEG', 'ORIG',
        ];
        $oblig = ['EX' => true, 'ORDONNANCE' => true, 'N_LIG' => true, 'D_EMIS' => true, 'TIT' => true, 'NAT' => true, 'M_BRUT' => true];
        $out = [];
        foreach ($ordre as $nom) {
            $ob = $oblig[$nom] ?? false;
            $out[] = match ($nom) {
                'ECHEANCE', 'D_EMIS', 'D_VISA' => ColonneDefinition::date($nom, $ob),
                'N_LIG' => ColonneDefinition::entier($nom, $ob),
                'M_BRUT', 'M_NET', 'M_REGL', 'M_RAP' => ColonneDefinition::montant($nom, $ob),
                default => ColonneDefinition::texte($nom, $ob),
            };
        }

        return $out;
    }
}