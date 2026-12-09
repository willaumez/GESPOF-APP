<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** §4.10 — État de rapprochement DGCPT ↔ DGI. */
final class FormatDgiMode extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'DGI-MODE';
    }

    public function libelle(): string
    {
        return 'Rapprochement DGCPT ↔ DGI par mode';
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::entier('MOIS', true),
            ColonneDefinition::texte('MODE', true),
            ColonneDefinition::entier('CODE_SROT', false),
            ColonneDefinition::montant('MONTANT', true),
        ];
    }
}