<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.2 — Règlements sur ordonnances (XRGV). */
final class FormatF2 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F2';
    }

    public function libelle(): string
    {
        return 'Règlements sur ordonnances (XRGV)';
    }

    public function colonnes(): array
    {
        $ordre = [
            'TYPE', 'TYPE_1', 'CATEG', 'EX', 'DAT_REGL', 'ORDONNANCE', 'N_REGL', 'D_EMIS', 'MIN', 'L_MIN',
            'MISSION', 'L_MIS', 'PROG', 'ACTION', 'TITRE', 'BOP', 'L_BOP', 'UO', 'L_UO', 'PC', 'LIB_PC',
            'L_PROG', 'NAT', 'NATURE', 'BANQUE', 'MDR', 'COMPTE_BANC', 'MATRIC', 'NOM', 'M_REGL', 'M_NET',
            'M_PREC_TVA', 'N_MANDAT_TVA', 'OBJET', 'NUM_BV', 'N_CBANQ', 'D_ECHE',
        ];
        $out = [];
        foreach ($ordre as $nom) {
            $type = match ($nom) {
                'DAT_REGL', 'D_EMIS', 'D_ECHE' => 'date',
                'M_REGL', 'M_NET', 'M_PREC_TVA' => 'montant',
                default => 'texte',
            };
            $out[] = match ($type) {
                'date' => ColonneDefinition::date($nom, in_array($nom, ['DAT_REGL', 'ORDONNANCE'], true)),
                'montant' => ColonneDefinition::montant($nom, $nom === 'M_REGL'),
                default => ColonneDefinition::texte($nom, in_array($nom, ['ORDONNANCE', 'N_REGL'], true)),
            };
        }

        return $out;
    }
}