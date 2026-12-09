<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\ControlesEquilibre;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
use PHPUnit\Framework\TestCase;

final class SrotAgregatsE06Test extends TestCase
{
    public function testTvaRemboursementsExclusDesFiscales(): void
    {
        self::assertNotContains('400', SrotAgregats::codesFiscalesHorsDouanes());
        self::assertNotContains('401', SrotAgregats::codesFiscalesHorsDouanes());
        self::assertContains('400', SrotAgregats::codesTvaRemboursements());
    }

    public function testCode200EtAffecteesPresents(): void
    {
        self::assertContains('200', SrotAgregats::codesAutresRecettesBudgetaires());
        self::assertContains('310', SrotAgregats::codesAutresRecettesBudgetaires());
    }

    public function testDontJkExclusDuTotalAnterieurs(): void
    {
        self::assertContains('J', SrotAgregats::codesDepensesAnt());
        self::assertNotContains('J', SrotAgregats::codesDepensesAntTotaux());
        self::assertNotContains('K', SrotAgregats::codesDepensesAntTotaux());
    }

    public function testDontAkExclusDesAgencesTotaux(): void
    {
        self::assertContains('AK', SrotAgregats::codesAgencesCourant());
        self::assertNotContains('AK', SrotAgregats::codesAgencesCourantTotaux());
        self::assertNotContains('AK', SrotAgregats::codesDepensesCourantBudgetaires());
    }

    public function testDBaseSansAabAacAad(): void
    {
        $base = SrotAgregats::codesDepensesNettesBase();
        self::assertContains('AZ', $base);
        self::assertContains('AAA', $base);
        self::assertNotContains('AAB', $base);
        self::assertNotContains('AAC', $base);
        self::assertNotContains('AAD', $base);
    }

    public function testControlesEquilibreZero(): void
    {
        $c = ControlesEquilibre::evaluer(
            '100.00',
            '40.00',
            '90.00',
            '30.00',
            '50.00',
            '20.00',
            '10.00',
            '40.00',
        );
        // rdNet=60, eqNet=60, srotNet=50-20-10+40=60
        self::assertTrue($c['ok']);
        self::assertSame('0.00', $c['diff_rd_equilibre']);
        self::assertSame('0.00', $c['diff_rd_srot']);
    }

    public function testControlesEquilibreEcart(): void
    {
        $c = ControlesEquilibre::evaluer(
            '100.00',
            '40.00',
            '80.00',
            '30.00',
            '50.00',
            '20.00',
            '10.00',
            '0.00',
        );
        self::assertFalse($c['ok']);
    }
}
