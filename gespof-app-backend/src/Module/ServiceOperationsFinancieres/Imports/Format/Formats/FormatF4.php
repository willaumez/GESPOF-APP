<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;

/** Règlements mandats TVA (XRGM) — colonnes DC TVA. */
final class FormatF4 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F4';
    }

    public function libelle(): string
    {
        return 'Règlements mandats TVA (XRGM)';
    }

    public function colonnes(): array
    {
        $noms = [
            'DAT_REGL', 'N_EMIS', 'N_REGL', 'D_EMIS', 'COMPTE', 'NAT', 'PC', 'MDR',
            'MATRIC', 'NOM', 'M_REGL', 'M_NET', 'NUM_BV', 'D_VISA', 'OBJET',
        ];

        return array_map(
            static fn (string $n): ColonneDefinition => match ($n) {
                'DAT_REGL', 'D_EMIS', 'D_VISA' => ColonneDefinition::date($n, $n === 'DAT_REGL'),
                'M_REGL', 'M_NET' => ColonneDefinition::montant($n, $n === 'M_REGL'),
                default => ColonneDefinition::texte($n, in_array($n, ['N_REGL', 'N_EMIS'], true)),
            },
            $noms,
        );
    }
}