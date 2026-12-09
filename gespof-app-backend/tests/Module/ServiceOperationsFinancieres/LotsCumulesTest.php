<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Depenses\Support\LotsCumules;
use PHPUnit\Framework\TestCase;

final class LotsCumulesTest extends TestCase
{
    public function testDeuxLotsCumulesRetientLePlusRecent(): void
    {
        // Janvier (mois 1) + novembre (mois 11) ont chacun un lot YTD.
        $mois = [1, 11];
        $nbLots = [1, 1];

        self::assertSame(1, LotsCumules::indexPeriodeRetenue($mois, $nbLots));
    }

    public function testIgnorePeriodesSansLot(): void
    {
        $mois = [1, 2, 3];
        $nbLots = [1, 0, 0];

        self::assertSame(0, LotsCumules::indexPeriodeRetenue($mois, $nbLots));
    }

    public function testAucunLot(): void
    {
        self::assertNull(LotsCumules::indexPeriodeRetenue([1, 2], [0, 0]));
    }

    public function testMoisJusquaExclutLeFutur(): void
    {
        self::assertSame([1, 2, 3], LotsCumules::moisJusqua([1, 2, 3, 4, 5], 3));
    }

    public function testEgaliteDeMoisPrendLeDernierIndex(): void
    {
        // Deux candidatures même mois → on garde le dernier (≥).
        self::assertSame(1, LotsCumules::indexPeriodeRetenue([5, 5], [1, 1]));
    }
}
