<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\ImpotsNomenclature;
use PHPUnit\Framework\TestCase;

final class ImpotsNomenclatureTest extends TestCase
{
    public function testAuMoins40CodesImpots(): void
    {
        $lignes = ImpotsNomenclature::lignes();
        self::assertGreaterThanOrEqual(40, \count($lignes));
        $codes = array_column($lignes, 'code');
        self::assertContains('184', $codes);
        self::assertContains('119', $codes);
    }
}
