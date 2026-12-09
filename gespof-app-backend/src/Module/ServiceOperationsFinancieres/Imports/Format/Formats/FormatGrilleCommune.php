<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\ModeFeuilleImport;

/** Base des grilles G-* (§4.9). */
abstract class FormatGrilleCommune extends AbstractFormatDefinition
{
    public function modeFeuille(): ModeFeuilleImport
    {
        return ModeFeuilleImport::NOM_EXACT;
    }

    public function nomFeuille(): ?string
    {
        return 'Données';
    }

    public function colonnes(): array
    {
        return self::colonnesGrilleMensuelle();
    }
}