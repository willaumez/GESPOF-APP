<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.8 — Fiches de comptes. */
final class FormatFicheCompte extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'FICHE-COMPTE';
    }

    public function libelle(): string
    {
        return 'Fiches de comptes (retenues pension, CNAMGS)';
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::texte('COMPTE', true),
            ColonneDefinition::date('D_CPTA', true),
            ColonneDefinition::texte('PIECE'),
            ColonneDefinition::texte('LIBELLE', false, ['LIBELLÉ']),
            ColonneDefinition::montant('DEBIT', false, [], true),
            ColonneDefinition::montant('CREDIT', false, [], true),
        ];
    }
}