<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeParDefaut;
use PHPUnit\Framework\TestCase;

/**
 * Lot 18 — règles de plage effective / enregistrable.
 */
final class PlageDatesTest extends TestCase
{
    public function testMoisPlageTopbarTelleQuelle(): void
    {
        $p = new PlageDates(
            new \DateTimeImmutable('2025-11-01'),
            new \DateTimeImmutable('2025-11-21'),
        );
        $eff = $p->effective(PeriodeParDefaut::MOIS);
        self::assertSame('2025-11-01', $eff['debut']->format('Y-m-d'));
        self::assertSame('2025-11-21', $eff['fin']->format('Y-m-d'));
        self::assertFalse($eff['ignore_debut_topbar']);
        self::assertTrue($p->estPlageMoisEnregistrable(PeriodeParDefaut::MOIS));
    }

    public function testMoisPartielApercu(): void
    {
        $p = new PlageDates(
            new \DateTimeImmutable('2025-11-05'),
            new \DateTimeImmutable('2025-11-21'),
        );
        self::assertFalse($p->estPlageMoisEnregistrable(PeriodeParDefaut::MOIS));
    }

    public function testMoisMultiMoisApercu(): void
    {
        $p = new PlageDates(
            new \DateTimeImmutable('2025-10-01'),
            new \DateTimeImmutable('2025-11-21'),
        );
        self::assertFalse($p->estPlageMoisEnregistrable(PeriodeParDefaut::MOIS));
    }

    public function testExerciceADateIgnoreDebutTopbar(): void
    {
        $p = new PlageDates(
            new \DateTimeImmutable('2025-11-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $eff = $p->effective(PeriodeParDefaut::EXERCICE_A_DATE);
        self::assertSame('2025-01-01', $eff['debut']->format('Y-m-d'));
        self::assertSame('2025-11-30', $eff['fin']->format('Y-m-d'));
        self::assertTrue($eff['ignore_debut_topbar']);
        self::assertTrue($p->estPlageMoisEnregistrable(PeriodeParDefaut::EXERCICE_A_DATE));
    }

    public function testDepuis2014(): void
    {
        $p = new PlageDates(
            new \DateTimeImmutable('2025-11-01'),
            new \DateTimeImmutable('2025-11-30'),
        );
        $eff = $p->effective(PeriodeParDefaut::DEPUIS_2014);
        self::assertSame('2014-01-01', $eff['debut']->format('Y-m-d'));
        self::assertSame('2025-11-30', $eff['fin']->format('Y-m-d'));
    }
}
