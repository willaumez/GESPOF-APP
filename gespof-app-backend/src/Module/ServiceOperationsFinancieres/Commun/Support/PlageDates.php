<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeParDefaut;

/**
 * Lot 18 — plage de dates de la topbar + période SROT active.
 */
final class PlageDates
{
    public function __construct(
        public readonly \DateTimeImmutable $debut,
        public readonly \DateTimeImmutable $fin,
        public readonly ?Periode $periode = null,
    ) {
    }

    public function debutIso(): string
    {
        return $this->debut->format('Y-m-d');
    }

    public function finIso(): string
    {
        return $this->fin->format('Y-m-d');
    }

    /**
     * Plage effective selon la portée du preset.
     *
     * @return array{debut: \DateTimeImmutable, fin: \DateTimeImmutable, ignore_debut_topbar: bool}
     */
    public function effective(PeriodeParDefaut $portee): array
    {
        return match ($portee) {
            PeriodeParDefaut::MOIS, PeriodeParDefaut::AUCUNE => [
                'debut' => $this->debut,
                'fin' => $this->fin,
                'ignore_debut_topbar' => false,
            ],
            PeriodeParDefaut::EXERCICE_A_DATE => [
                'debut' => new \DateTimeImmutable(sprintf('%d-01-01', (int) $this->fin->format('Y'))),
                'fin' => $this->fin,
                'ignore_debut_topbar' => true,
            ],
            PeriodeParDefaut::DEPUIS_2014 => [
                'debut' => new \DateTimeImmutable('2014-01-01'),
                'fin' => $this->fin,
                'ignore_debut_topbar' => true,
            ],
        };
    }

    /**
     * Pour un preset MOIS : enregistrable si début = 1er du mois de la date de fin.
     */
    public function estPlageMoisEnregistrable(PeriodeParDefaut $portee): bool
    {
        if ($portee !== PeriodeParDefaut::MOIS) {
            // EXERCICE_A_DATE / DEPUIS_2014 : la plage effective est toujours « canonique ».
            return \in_array($portee, [PeriodeParDefaut::EXERCICE_A_DATE, PeriodeParDefaut::DEPUIS_2014], true);
        }
        $eff = $this->effective($portee);
        $premier = $eff['fin']->modify('first day of this month')->setTime(0, 0);

        return $eff['debut']->format('Y-m-d') === $premier->format('Y-m-d')
            && $eff['debut']->format('Y-m') === $eff['fin']->format('Y-m');
    }
}
