<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.1 — Opérations IG (VIDR). */
final class FormatF1 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F1';
    }

    public function libelle(): string
    {
        return 'Opérations IG (export VIDR)';
    }

    public function colonnes(): array
    {
        $ordre = [
            'C_PCA', 'D_CPTA', 'N_REGL', 'N_LIG_R', 'C_TYP_OP', 'N_OP', 'N_LIG_OP', 'C_GUIC',
            'N_MATTIR', 'L_NP', 'C_OPE', 'C_IT', 'C_NAT', 'C_REF1', 'C_REF2', 'M_REGL',
            'C_NOP', 'C_MDR', 'N_CHEQ', 'C_CAIS',
        ];
        $oblig = ['D_CPTA' => true, 'N_REGL' => true, 'C_IT' => true, 'M_REGL' => true, 'C_NOP' => true];
        $types = [
            'D_CPTA' => 'date', 'N_REGL' => 'entier', 'N_LIG_R' => 'entier', 'N_OP' => 'entier',
            'N_LIG_OP' => 'entier', 'M_REGL' => 'montant',
        ];
        $out = [];
        foreach ($ordre as $nom) {
            $type = $types[$nom] ?? 'texte';
            $col = match ($type) {
                'date' => ColonneDefinition::date($nom, $oblig[$nom] ?? false),
                'entier' => ColonneDefinition::entier($nom, $oblig[$nom] ?? false),
                'montant' => ColonneDefinition::montant($nom, $oblig[$nom] ?? false),
                default => ColonneDefinition::texte($nom, $oblig[$nom] ?? false),
            };
            $out[] = $col;
        }

        return $out;
    }
}