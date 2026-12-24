<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.4 — Situation des crédits délégués (CDEL). */
final class FormatF6 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F6';
    }

    public function libelle(): string
    {
        return 'Situation des crédits délégués (CDEL)';
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::entier('AAGEST', true),
            ColonneDefinition::texte('C_PCB', false, ['PC']),
            ColonneDefinition::texte('L_PCB'),
            ColonneDefinition::texte('N_AD', false, ['N° AD']),
            ColonneDefinition::texte('C_MIN', false, ['MINISTERE']),
            ColonneDefinition::texte('C_MIS', false, ['MISSION']),
            ColonneDefinition::texte('L_MIS'),
            ColonneDefinition::texte('C_PROG', false, ['PROGRAMME']),
            ColonneDefinition::texte('C_ACT', false, ['ACTION']),
            ColonneDefinition::texte('C_TITR', true, ['TITRE']),
            ColonneDefinition::texte('C_BOP'),
            ColonneDefinition::texte('C_UO'),
            ColonneDefinition::texte('L_UO'),
            ColonneDefinition::montant('M_DEL', false, ['MONTANT']),
            // Montant réglé : rapprochement avec les règlements IG des crédits délégués (facultatif).
            ColonneDefinition::montant('M_REGL', false, ['MONTANT REGLE', 'MONTANT_REGLE']),
            ColonneDefinition::montant('RAP', true, ['RESTE À PAYER', 'RESTE_A_PAYER']),
        ];
    }
}