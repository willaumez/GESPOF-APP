<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\RecettesFiscalesDgiVersement;
use PHPUnit\Framework\TestCase;

final class RecettesFiscalesDgiVersementTest extends TestCase
{
    public function testSommeDesModesParCodeMois(): void
    {
        $agg = RecettesFiscalesDgiVersement::agregatsParCodeMois([
            ['rubrique_code' => '200', 'mois' => 11, 'montant' => '100.00'],
            ['rubrique_code' => '200', 'mois' => 11, 'montant' => '50.50'],
            ['rubrique_code' => '184', 'mois' => 11, 'montant' => '10.00'],
            ['rubrique_code' => '184', 'mois' => 1, 'montant' => '0.00'],
        ]);

        self::assertCount(2, $agg);
        self::assertSame('184', $agg[0]['rubrique_code']);
        self::assertSame(11, $agg[0]['mois']);
        self::assertSame('10.00', $agg[0]['montant']);
        self::assertSame('200', $agg[1]['rubrique_code']);
        self::assertSame('150.50', $agg[1]['montant']);
    }

    public function testSourceDgi(): void
    {
        self::assertSame('dgi', RecettesFiscalesDgiVersement::SOURCE);
    }
}
