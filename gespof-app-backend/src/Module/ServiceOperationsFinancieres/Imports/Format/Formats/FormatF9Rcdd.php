<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.5 — Déversements (RCDD). */
final class FormatF9Rcdd extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F9';
    }

    public function libelle(): string
    {
        return 'Déversements solde et pension (RCDD)';
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::texte('C_DEV', false, [], true),
            ColonneDefinition::texte('L_DEV', false, ['DÉVERSEMENT'], true),
            ColonneDefinition::date('D_DEV', true, ['DATE']),
            ColonneDefinition::date('D_VALEUR', false, ['DATE DE VALEUR']),
            ColonneDefinition::entier('NOMBRE', false, ['NB_REGL', 'NB RÈGL.']),
            ColonneDefinition::montant('M_BRUT', true, ['BRUT']),
            ColonneDefinition::montant('M_NET', true, ['MONTANT NET']),
            ColonneDefinition::date('D_VALID', false, ['DATE DE VALIDATION']),
        ];
    }
}