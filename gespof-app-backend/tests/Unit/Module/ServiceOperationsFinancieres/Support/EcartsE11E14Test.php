<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Enum\NatureAjustement;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Srot\Support\AjustementsNomenclature;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
use PHPUnit\Framework\TestCase;

final class EcartsE11E14Test extends TestCase
{
    public function testTypesGazEtRmpGaz(): void
    {
        self::assertSame('265', TypeRecetteTransfert::GAZ->rubriqueCode());
        self::assertSame('265', TypeRecetteTransfert::RMP_GAZ->rubriqueCode());
        self::assertTrue(TypeRecetteTransfert::GAZ->consolider());
        self::assertSame(
            TypeRecetteTransfert::RMP_GAZ,
            TypeRecetteTransfert::depuisLibelleCompte('RMP Gaz'),
        );
        self::assertSame(
            TypeRecetteTransfert::IS,
            TypeRecetteTransfert::depuisLibelleCompte('IS Régularisé'),
        );
        self::assertContains('265', SrotAgregats::codesPetrole());
    }

    public function testAjustementsRefuseRegroupementEtDonneSrot(): void
    {
        self::assertTrue(AjustementsNomenclature::estRegroupement(NatureAjustement::DEPENSE, '1'));
        self::assertTrue(AjustementsNomenclature::estRegroupement(NatureAjustement::DEPENSE, '2'));
        self::assertFalse(AjustementsNomenclature::estRegroupement(NatureAjustement::DEPENSE, '1D5'));
        self::assertSame('D5', AjustementsNomenclature::codeSrot(NatureAjustement::DEPENSE, '1D5'));
        self::assertSame('G', AjustementsNomenclature::codeSrot(NatureAjustement::DEPENSE, '1G'));
        self::assertSame('D8', AjustementsNomenclature::codeSrot(NatureAjustement::DEPENSE, '2D8'));
        self::assertSame('I3', AjustementsNomenclature::codeSrot(NatureAjustement::DEPENSE, '3I'));
        self::assertContains('D5', SrotAgregats::codesDepensesAntTotaux());
        self::assertContains('B5', SrotAgregats::codesInvestissementCourant());
        self::assertContains('I3', SrotAgregats::codesAutresCourant());
    }
}
