<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DateFlechage;
use PHPUnit\Framework\TestCase;

final class DateFlechageTest extends TestCase
{
    public function testLaDateDeReglementPrimeSurLaDateComptable(): void
    {
        $date = DateFlechage::pourLigne(['d_regl' => '14/03/2025', 'd_cpta' => '2025-04-02', 'mois' => 5], 2025, 11);

        self::assertSame('2025-03-14', $date->format('Y-m-d'));
    }

    public function testLaDateComptableSertPourLesAvancesEtCreditsDelegues(): void
    {
        self::assertSame('2025-04-02', DateFlechage::pourLigne(['d_cpta' => '2025-04-02'], 2025, 11)->format('Y-m-d'));
    }

    public function testSansDateFinDuMoisDeLOperationSinonDeLaPeriode(): void
    {
        self::assertSame('2024-02-29', DateFlechage::pourLigne(['mois' => 2], 2024, 11)->format('Y-m-d'));
        self::assertSame('2025-11-30', DateFlechage::pourLigne(['d_regl' => ''], 2025, 11)->format('Y-m-d'));
        self::assertSame('2025-11-30', DateFlechage::pourLigne(['mois' => 13, 'd_cpta' => 'pas une date'], 2025, 11)->format('Y-m-d'));
    }

    public function testValeursDeDate(): void
    {
        self::assertSame('2025-01-31 00:00', DateFlechage::depuisValeur(new \DateTimeImmutable('2025-01-31 15:40'))?->format('Y-m-d H:i'));
        self::assertSame('2025-01-31', DateFlechage::depuisValeur('2025-01-31 00:00:00')?->format('Y-m-d'));
        self::assertNull(DateFlechage::depuisValeur(null));
        self::assertNull(DateFlechage::depuisValeur('31.01.2025'));
    }
}
