<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

enum PorteeExtraction: string
{
    case MOIS = 'MOIS';
    case CUMUL = 'CUMUL';
    case DEPUIS_2014 = 'DEPUIS_2014';
    case UNE_FOIS = 'UNE_FOIS';

    public function libelle(): string
    {
        return match ($this) {
            self::MOIS => 'Mois',
            self::CUMUL => 'Cumul',
            self::DEPUIS_2014 => 'Depuis 2014',
            self::UNE_FOIS => 'Une fois',
        };
    }

    public static function depuisPeriode(PeriodeParDefaut $periode): self
    {
        return match ($periode) {
            PeriodeParDefaut::MOIS => self::MOIS,
            PeriodeParDefaut::EXERCICE_A_DATE => self::CUMUL,
            PeriodeParDefaut::DEPUIS_2014 => self::DEPUIS_2014,
            PeriodeParDefaut::AUCUNE => self::UNE_FOIS,
        };
    }
}
