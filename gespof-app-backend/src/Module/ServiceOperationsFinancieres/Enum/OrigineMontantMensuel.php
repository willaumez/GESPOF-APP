<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Enum;

enum OrigineMontantMensuel: string
{
    case AUTO = 'AUTO';
    case MANUEL = 'MANUEL';
    case AJUSTEMENT = 'AJUSTEMENT';
    /** Exécution N-1 saisie dans l'exercice courant (ECARTS E-24). */
    case N1 = 'N1';

    /** Origines comptées dans la SROT (N-1 exclu, E-24). */
    public const SROT = [self::AUTO, self::MANUEL, self::AJUSTEMENT];

    public function libelle(): string
    {
        return match ($this) {
            self::AUTO => 'Automatique',
            self::MANUEL => 'Manuel',
            self::AJUSTEMENT => 'Ajustement',
            self::N1 => 'Exécution N-1',
        };
    }
}
